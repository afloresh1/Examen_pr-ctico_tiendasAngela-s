<?php

namespace App\Http\Controllers;

use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController
{
    public function report(Request $r, SalesController $sales): array
    {
        $f = Store::filters($r);
        $f['from'] ??= now()->startOfMonth()->toDateString();
        $f['to'] ??= now()->toDateString();
        $manager = Store::user($r)->manager();
        $location = Store::scope($r);
        $q = $sales->query($r,$f)->whereNull('s.cancelled_at');
        $items = DB::table('sale_items as i')->joinSub((clone $q)->select('s.id','s.created_at'), 'sold', 'sold.id','=','i.sale_id')
            ->join('products as p','p.id','=','i.product_id');
        Store::productFilters($items,$f,'p.');
        if (!empty($f['product_id'])) {
            $items->where('i.product_id',$f['product_id']);
        }
        $summary = (clone $items)->selectRaw('COUNT(DISTINCT i.sale_id) AS transactions, COALESCE(SUM(i.quantity),0) AS units,
             COALESCE(SUM(i.total),0) AS total, COALESCE(SUM(i.quantity*i.unit_cost),0) AS cost')->first();
        $ranking = (clone $items)->selectRaw('p.name, SUM(i.quantity) AS units, SUM(i.total) AS total'.($manager ? ', SUM(CAST(i.total AS SIGNED)-CAST(i.quantity*i.unit_cost AS SIGNED)) AS margin' : ''))
            ->groupBy('p.name');
        $daily = (clone $items)->selectRaw('DATE(sold.created_at) AS date, SUM(i.total) AS total')
            ->groupByRaw('DATE(sold.created_at)')->orderBy('date')->limit(366)->get();
        $performance = (clone $q)->joinSub((clone $items)->selectRaw('i.sale_id, SUM(i.total) AS filtered_total')->groupBy('i.sale_id'),
            'lines','lines.sale_id','=','s.id')->selectRaw('l.name AS location, u.name AS seller, COUNT(*) AS transactions, SUM(lines.filtered_total) AS total')
            ->groupBy('l.id','l.name','u.id','u.name')->orderByDesc('total')->limit(100)->get();
        $demand = (clone $items)->selectRaw('p.size, SUM(i.quantity) AS units')->groupBy('p.size')->orderByDesc('units')->limit(5)->get();
        $result = ['from'=>$f['from'],'to'=>$f['to'],'total'=>$summary->total,'units'=>$summary->units,'transactions'=>$summary->transactions,
            'top'=>(clone $ranking)->orderByDesc('units')->orderBy('p.name')->limit(10)->get(),
            'least'=>$ranking->orderBy('units')->orderBy('p.name')->limit(10)->get(),
            'daily'=>$daily,'performance'=>$performance,'demand'=>$demand];
        if ($manager) {
            $expense = DB::table('cash_entries as e')->join('cash_sessions as c','c.id','=','e.cash_session_id')->where('e.kind','expense')
                ->when($location !== null,fn ($q) => $q->where('c.location_id',$location));
            Store::dates($expense,$f,'e.created_at');
            $result['cost'] = (int) $summary->cost;
            $result['expenses'] = (int) $expense->sum('e.amount');
            $result['gross'] = (int) $summary->total - $result['cost'];
            $result['net'] = $result['gross'] - $result['expenses'];
        }
        return $result;
    }

    public function alerts(Request $r): array
    {
        $f = Store::filters($r);
        $location = Store::scope($r);
        $q = DB::table('stock as s')->join('products as p','p.id','=','s.product_id')->join('locations as l','l.id','=','s.location_id')
            ->where('p.active',true)->where('l.active',true)->when($location !== null,fn ($q) => $q->where('s.location_id',$location));
        Store::productFilters($q,$f,'p.');
        $columns = ['p.id','p.name','p.sku','p.size','p.threshold','p.featured_size','l.name as location',
            DB::raw('s.quantity-s.reserved AS available'),DB::raw('GREATEST(p.threshold+1-(s.quantity-s.reserved),0) AS reorder')];
        $low = (clone $q)->whereRaw('s.quantity-s.reserved <= p.threshold')->orderBy('available')->orderByDesc('p.featured_size')->orderBy('p.name')
            ->limit(150)->get($columns);
        $stagnant = [];
        if (Store::user($r)->manager()) {
            $since = now()->subDays(DB::table('settings')->where('id',1)->value('stagnant_days'));
            $stagnant = $q->whereColumn('s.quantity','>','s.reserved')->where('p.created_at','<=',$since)
                ->whereNotExists(fn ($query) => $query->from('sales as v')->join('sale_items as i','i.sale_id','=','v.id')
                    ->whereColumn('v.location_id','s.location_id')->whereColumn('i.product_id','s.product_id')
                    ->whereNull('v.cancelled_at')->where('v.created_at','>=',$since))
                ->orderByDesc('available')->orderBy('p.name')->limit(150)->get($columns);
        }
        return ['low'=>$low,'stagnant'=>$stagnant];
    }
}
