<?php

namespace App\Http\Controllers;

use App\Services\Stock;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController
{
    public function index(Request $r)
    {
        return $this->stock($r, Store::scope($r));
    }

    public function other(Request $r)
    {
        $location = (int) $r->validate(['location_id'=>'required|integer|exists:locations,id'])['location_id'];
        abort_unless(DB::table('locations')->where(['id'=>$location,'active'=>true])->exists(),404);
        if (!Store::user($r)->manager()) {
            Store::selected($r);
        }
        return $this->stock($r, $location, true);
    }

    public function places(Request $r)
    {
        if (!Store::user($r)->manager()) {
            Store::selected($r);
        }
        return DB::table('locations')->where('active',true)->orderBy('name')->get(['id','name']);
    }

    private function stock(Request $r, ?int $location, bool $forTransfer = false)
    {
        $filters = Store::filters($r);
        $query = DB::table('stock as s')->join('products as p','p.id','=','s.product_id')->join('locations as l','l.id','=','s.location_id')
            ->where('p.active',true)->where('l.active',true)->when($location !== null, fn ($q) => $q->where('s.location_id',$location));
        if ($forTransfer) {
            $query->whereColumn('s.quantity','>','s.reserved');
        }
        Store::productFilters($query, $filters, 'p.');
        $columns = ['p.id','p.sku','p.name','p.category','p.size','p.color','p.image','p.promo_percent',
            's.location_id','l.name as location',DB::raw('s.quantity - s.reserved as available')];
        if (!$forTransfer) {
            array_push($columns, 'p.price','p.min_price','p.max_price','p.threshold','p.featured_size','s.quantity','s.reserved');
        }
        return $query->orderBy('p.name')->orderBy('p.id')->orderBy('s.location_id')->paginate(40, $columns);
    }

    public function change(Request $r)
    {
        $d = $r->validate(['location_id'=>'required|integer|exists:locations,id','product_id'=>'required|integer|exists:products,id',
            'kind'=>'required|in:entry,adjustment','quantity'=>'required|integer|between:-100000,100000','reason'=>'required|string|max:350',
            'provider_id'=>'nullable|integer|exists:providers,id','acquisition_cost'=>'nullable|integer|between:0,100000000']);
        if (!$d['quantity'] || ($d['kind'] === 'entry' && $d['quantity'] < 1)) {
            Store::fail('Indica un ingreso positivo o un ajuste distinto de cero.', 'quantity');
        }
        return DB::transaction(function () use ($r,$d) {
            Store::location((int) $d['location_id']);
            $p = DB::table('products')->lockForUpdate()->find($d['product_id']);
            if (!$p?->active) {
                Store::fail('La prenda está archivada.', 'product_id');
            }
            $s = Stock::lock($d['location_id'],$d['product_id']);
            Stock::update($s, $d['quantity']);
            if ($d['kind'] === 'entry' && isset($d['acquisition_cost'])) {
                $totalUnits = (int) DB::table('stock')->where('product_id',$p->id)->sum('quantity');
                $previousUnits = $totalUnits - $d['quantity'];
                $weighted = (int) round(($p->cost * $previousUnits + $d['quantity'] * $d['acquisition_cost']) / $totalUnits);
                DB::table('products')->where('id',$p->id)->update(['cost'=>$weighted]);
                if (!empty($d['provider_id'])) {
                    DB::table('product_providers')->upsert([['product_id'=>$p->id,'provider_id'=>$d['provider_id'],
                        'acquisition_cost'=>$d['acquisition_cost']]], ['product_id','provider_id'], ['acquisition_cost']);
                }
            }
            Stock::log(Store::user($r)->id,$d['location_id'],$p->id,$d['quantity'],$d['kind'],$d['provider_id'] ?? null,$d['reason']);
            Store::audit($r, 'stock.'.$d['kind'], ['product_id'=>$p->id,'quantity'=>$d['quantity']], $d['location_id']);
            return ['available'=>Stock::available($s) + $d['quantity']];
        }, 4);
    }

    public function movements(Request $r)
    {
        $f = Store::filters($r);
        $q = DB::table('stock_movements as m')->join('products as p','p.id','=','m.product_id')
            ->join('users as u','u.id','=','m.user_id')->join('locations as l','l.id','=','m.location_id')
            ->when(Store::scope($r)!==null, fn ($q) => $q->where('m.location_id',Store::scope($r)))
            ->when(!empty($f['product_id']),fn ($q) => $q->where('m.product_id',$f['product_id']));
        Store::productFilters($q,$f,'p.');
        Store::dates($q,$f,'m.created_at');
        return $q->orderByDesc('m.id')->paginate(40,['m.*','p.name as product','u.name as actor','l.name as location']);
    }

    public function transfers(Request $r)
    {
        $f = Store::filters($r);
        $location = Store::scope($r);
        $q = DB::table('transfers as t')->join('products as p','p.id','=','t.product_id')
            ->join('locations as a','a.id','=','t.from_id')->join('locations as b','b.id','=','t.to_id')
            ->join('users as rq','rq.id','=','t.requested_by')->leftJoin('users as sn','sn.id','=','t.sent_by')
            ->leftJoin('users as rc','rc.id','=','t.received_by')
            ->when($location !== null,fn ($q) => $q->where(fn ($w) => $w->where('t.from_id',$location)->orWhere('t.to_id',$location)));
        Store::dates($q,$f,'t.requested_at');
        Store::productFilters($q,$f,'p.');
        return $q->orderByDesc('t.id')->paginate(40,['t.*','p.name as product','p.sku','a.name as origin','b.name as destination',
            'rq.name as requester','sn.name as sender','rc.name as receiver']);
    }

    public function requestTransfer(Request $r)
    {
        $d = $r->validate(['product_id'=>'required|integer|exists:products,id','from_id'=>'required|integer|exists:locations,id',
            'to_id'=>'required|integer|different:from_id|exists:locations,id','quantity'=>'required|integer|between:1,100000']);
        $this->permit($r, (int) $d['from_id'], (int) $d['to_id']);
        return DB::transaction(function () use ($r,$d) {
            foreach ($this->ordered($d['from_id'],$d['to_id']) as $id) {
                Store::location($id);
            }
            if (!DB::table('products')->where('active',true)->where('id',$d['product_id'])->exists()) {
                Store::fail('La prenda está archivada.', 'product_id');
            }
            $s = Stock::lock($d['from_id'],$d['product_id']);
            if (Stock::available($s) < $d['quantity']) {
                Store::fail('El origen no tiene suficientes unidades disponibles.', 'quantity');
            }
            $id = DB::table('transfers')->insertGetId($d + ['state'=>'requested','requested_by'=>Store::user($r)->id]);
            Store::audit($r, 'transfer.requested', ['id'=>$id], $d['from_id']);
            return ['id'=>$id];
        },4);
    }

    public function changeTransfer(Request $r, int $id, string $operation)
    {
        $data = $r->validate(['received'=>($operation === 'receive' ? 'required' : 'nullable').'|integer|min:0','reason'=>'nullable|string|max:350']);
        return DB::transaction(function () use ($r,$id,$operation,$data) {
            $t = DB::table('transfers')->lockForUpdate()->find($id);
            abort_unless($t,404);
            $sellerStation = Store::station($r);
            $actor = Store::user($r);
            $this->permit($r, (int) $t->from_id, (int) $t->to_id);
            $places = $this->ordered($t->from_id,$t->to_id);
            foreach ($places as $place) {
                Store::location($place);
            }
            $source = Stock::lock($t->from_id,$t->product_id);
            if ($operation === 'send' && $t->state === 'requested') {
                abort_unless($actor->manager() || $sellerStation === (int) $t->from_id,403,'El puesto de origen debe despachar.');
                if (!DB::table('products')->where(['id'=>$t->product_id,'active'=>true])->exists()) {
                    Store::fail('La prenda está archivada. Cancela la solicitud.');
                }
                Stock::update($source,0,$t->quantity);
                $changes = ['state'=>'sent','sent_by'=>$actor->id,'sent_at'=>now()];
            } elseif ($operation === 'receive' && $t->state === 'sent') {
                abort_unless($actor->manager() || $sellerStation === (int) $t->to_id,403,'El puesto de destino debe recibir.');
                $received = $data['received'] ?? null;
                if ($received === null || $received > $t->quantity || ($received != $t->quantity && empty($data['reason']))) {
                    Store::fail('Indica la cantidad recibida y explica cualquier diferencia.', 'received');
                }
                Stock::update($source,-$received,-$t->quantity);
                if ($received > 0) {
                    $target = Stock::lock($t->to_id, $t->product_id);
                    Stock::update($target,$received);
                    Stock::log($actor->id,$t->from_id,$t->product_id,-$received,'transfer_out',$id,$data['reason'] ?? null);
                    Stock::log($actor->id,$t->to_id,$t->product_id,$received,'transfer_in',$id,$data['reason'] ?? null);
                }
                $changes = ['state'=>'received','received'=>$received,'received_by'=>$actor->id,'received_at'=>now(),'reason'=>$data['reason'] ?? null];
            } elseif ($operation === 'cancel' && in_array($t->state,['requested','sent'],true)) {
                abort_unless($actor->manager() || $t->state === 'requested',403,'Un administrador debe cancelar el despacho.');
                if (empty($data['reason'])) {
                    Store::fail('Indica el motivo de la cancelación.', 'reason');
                }
                if ($t->state === 'sent') {
                    Stock::update($source,0,-$t->quantity);
                }
                $changes = ['state'=>'cancelled','reason'=>$data['reason']];
            } else {
                Store::fail('El traslado ya no admite esta operación.');
            }
            DB::table('transfers')->where('id',$id)->update($changes);
            Store::audit($r, 'transfer.'.$operation, ['id'=>$id,'state'=>$changes['state']], $sellerStation ?? $t->from_id);
            return ['id'=>$id,'state'=>$changes['state']];
        },4);
    }

    private function permit(Request $r, int $from, int $to): void
    {
        abort_unless(Store::user($r)->manager() || in_array(Store::station($r),[$from,$to],true),403,'El traslado debe incluir tu puesto.');
    }

    private function ordered(int $from, int $to): array
    {
        return [min($from,$to),max($from,$to)];
    }
}
