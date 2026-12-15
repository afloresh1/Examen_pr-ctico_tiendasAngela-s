<?php

namespace App\Http\Controllers;

use App\Services\Cash;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashController
{
    public function status(Request $r)
    {
        $f = Store::filters($r);
        $location = Store::user($r)->manager() ? ($f['location_id'] ?? Store::station($r)) : Store::station($r);
        if (!$location) {
            return ['open'=>false, 'cash'=>null,'history'=>[]];
        }
        $cash = DB::table('cash_sessions')->where('open_location',$location)->first();
        if (!Store::user($r)->manager()) {
            return ['open'=>(bool) $cash,'opened_at'=>$cash?->opened_at];
        }
        $history = DB::table('cash_sessions as c')->join('users as u','u.id','=','c.opened_by')
            ->leftJoin('users as closer','closer.id','=','c.closed_by')->where('c.location_id',$location)->whereNotNull('c.closed_at');
        Store::dates($history,$f,'c.closed_at');
        return ['open'=>(bool) $cash, 'cash'=>$cash, 'summary'=>$cash ? Cash::summary($cash) : null,
            'history'=>$history->orderByDesc('c.id')->paginate(25,['c.*','u.name as opener','closer.name as closer']),
            'entries'=>$cash ? DB::table('cash_entries')->where('cash_session_id',$cash->id)->orderByDesc('id')->limit(100)->get() : []];
    }

    public function open(Request $r)
    {
        $d = $r->validate(['location_id'=>'required|integer|exists:locations,id','opening'=>'required|integer|between:0,1000000000']);
        return DB::transaction(function () use ($r,$d) {
            Store::location($d['location_id']);
            if (DB::table('cash_sessions')->where('open_location',$d['location_id'])->exists()) {
                Store::fail('Este puesto ya tiene una caja abierta.');
            }
            $id = DB::table('cash_sessions')->insertGetId($d + ['opened_by'=>Store::user($r)->id]);
            Store::audit($r,'cash.opened',['id'=>$id],$d['location_id']);
            return ['id'=>$id];
        },4);
    }

    public function close(Request $r)
    {
        $d = $r->validate(['location_id'=>'required|integer|exists:locations,id','counted'=>'required|integer|between:0,1000000000']);
        return DB::transaction(function () use ($r,$d) {
            Store::location($d['location_id']);
            $cash = Cash::open($d['location_id']);
            $summary = Cash::summary($cash);
            DB::table('cash_sessions')->where('id',$cash->id)->update(['counted'=>$d['counted'],
                'expected'=>$summary['expected'],'closed_by'=>Store::user($r)->id,'closed_at'=>now()]);
            Store::audit($r,'cash.closed',['id'=>$cash->id,'difference'=>$d['counted']-$summary['expected']],$d['location_id']);
            return $summary + ['difference'=>$d['counted']-$summary['expected']];
        },4);
    }

    public function entry(Request $r)
    {
        $d = $r->validate(['location_id'=>'required|integer|exists:locations,id','kind'=>'required|in:income,outflow,expense',
            'amount'=>'required|integer|between:1,1000000000','reason'=>'required|string|max:350']);
        return DB::transaction(function () use ($r,$d) {
            Store::location($d['location_id']);
            $cash = Cash::open($d['location_id']);
            if ($d['kind'] !== 'income' && Cash::summary($cash)['expected'] < $d['amount']) {
                Store::fail('El efectivo disponible no cubre este movimiento.');
            }
            $id = DB::table('cash_entries')->insertGetId(['cash_session_id'=>$cash->id,'user_id'=>Store::user($r)->id,
                'kind'=>$d['kind'],'amount'=>$d['amount'],'reason'=>$d['reason']]);
            Store::audit($r,'cash.entry',['id'=>$id,'kind'=>$d['kind']],$d['location_id']);
            return ['id'=>$id];
        },4);
    }
}
