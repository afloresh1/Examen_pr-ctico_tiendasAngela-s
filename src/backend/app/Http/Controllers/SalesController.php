<?php

namespace App\Http\Controllers;

use App\Services\Fiscal;
use App\Services\Sales;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesController
{
    public function index(Request $r)
    {
        $filters = Store::filters($r);
        return $this->query($r,$filters)->orderByDesc('s.id')->paginate(35,['s.id','s.created_at','s.kind','s.total',
            's.cancelled_at','s.payment_name','u.name as seller','l.name as location','d.status as fiscal_status','d.series','d.number']);
    }

    public function query(Request $r, array $f)
    {
        $q = DB::table('sales as s')->join('users as u','u.id','=','s.user_id')
            ->join('locations as l','l.id','=','s.location_id')
            ->leftJoin('fiscal_documents as d',fn ($join) => $join->on('d.sale_id','=','s.id')->on('d.kind','=','s.kind'));
        $location = Store::scope($r);
        if ($location !== null) {
            $q->where('s.location_id',$location);
        }
        foreach (['user_id','payment_method_id'] as $key) {
            if (!empty($f[$key])) {
                $q->where('s.'.$key,$f[$key]);
            }
        }
        if (!empty($f['product_id']) || !empty($f['q'])) {
            $q->whereExists(fn ($sub) => $sub->from('sale_items as i')->whereColumn('i.sale_id','s.id')
                ->when(!empty($f['product_id']),fn ($w) => $w->where('i.product_id',$f['product_id']))
                ->when(!empty($f['q']),fn ($w) => $w->where(fn ($w) => $w->where('i.name','like','%'.$f['q'].'%')->orWhere('i.sku','like','%'.$f['q'].'%'))));
        }
        Store::dates($q,$f,'s.created_at');
        return $q;
    }

    public function detail(Request $r, int $id): array
    {
        $sale = $this->query($r,[])->where('s.id',$id)->first(['s.*','u.name as seller','l.name as location']);
        abort_unless($sale,404,'Venta no disponible en este puesto.');
        $sale->customer = json_decode($sale->customer_snapshot ?? 'null',true);
        $private = Store::user($r)->manager() || (int) $sale->user_id === Store::user($r)->id;
        if (!$private) {
            $sale->customer = null;
        }
        unset($sale->customer_snapshot,$sale->request_id,$sale->cost);
        return ['sale'=>$sale,'items'=>DB::table('sale_items')->where('sale_id',$id)->orderBy('id')
            ->get(['product_id','sku','name','quantity','unit_price','promo_percent','total','taxable','igv']),
            'documents'=>DB::table('fiscal_documents')->where('sale_id',$id)->orderBy('id')
                ->get($private ? ['id','kind','series','number','issued_at','mode','status','message','pdf_url','xml_url','cdr_url']
                    : ['id','kind','series','number','issued_at','mode','status'])];
    }

    public function save(Request $r, Sales $sales)
    {
        $data = $r->validate([
            'request_id'=>'required|uuid','payment_method_id'=>'required|integer|exists:payment_methods,id','kind'=>'required|in:note,receipt,invoice',
            'discount_type'=>'nullable|in:none,fixed,percent','discount_value'=>'nullable|integer|between:0,100000000',
            'items'=>'required|array|min:1|max:40','items.*.product_id'=>'required|integer|distinct|exists:products,id',
            'items.*.quantity'=>'required|integer|between:1,500','items.*.unit_price'=>'nullable|integer|between:1,100000000',
            'customer'=>'nullable|array','customer.doc_type'=>'nullable|in:dni,ruc,ce,passport','customer.name'=>'nullable|string|max:160',
            'customer.document'=>'nullable|string|max:15','customer.address'=>'nullable|string|max:250',
        ]);
        if (($data['discount_type'] ?? '') === 'percent' && ($data['discount_value'] ?? 0) > 99) {
            Store::fail('El descuento porcentual debe ser menor que 100.', 'discount_value');
        }
        try {
            $id = $sales->register($r,$data);
        } catch (\Illuminate\Validation\ValidationException $error) {
            $message = $error->errors()['items'][0] ?? '';
            if (str_starts_with($message,'El precio de ')) {
                Store::audit($r,'sale.unusual_price',['warning'=>$message]);
            }
            throw $error;
        }
        return $this->detail($r,$id);
    }

    public function reverse(Request $r, Sales $sales, int $id)
    {
        $reason = $r->validate(['reason'=>'required|string|min:5|max:350'])['reason'];
        return $sales->reverse($r,$id,$reason);
    }

    public function customers(Request $r)
    {
        $data = $r->validate(['document'=>'required|string|min:5|max:15']);
        $query = DB::table('customers as c')->where('c.document',strtoupper($data['document']));
        if (!Store::user($r)->manager()) {
            $query->whereExists(fn ($q) => $q->from('sales as s')->whereColumn('s.customer_id','c.id')
                ->where(['s.user_id'=>Store::user($r)->id,'s.location_id'=>Store::selected($r)]));
        }
        return $query->limit(4)->get(['doc_type','document','name','address']);
    }

    public function checkDocument(Request $r, int $id)
    {
        $doc = DB::table('fiscal_documents')->find($id);
        abort_unless($doc,404);
        abort_unless($this->query($r,[])->where('s.id',$doc->sale_id)->exists(),404);
        Fiscal::process($id);
        return $this->detail($r,$doc->sale_id);
    }
}
