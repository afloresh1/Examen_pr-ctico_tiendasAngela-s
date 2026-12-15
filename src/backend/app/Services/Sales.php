<?php

namespace App\Services;

use App\Support\Store;
use Brick\Math\BigInteger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Sales
{
    public function register(Request $r, array $data): int
    {
        $actor = Store::user($r);
        $location = Store::selected($r);
        return DB::transaction(function () use ($r,$data,$actor,$location) {
            // Serializa también los reintentos entre puestos y conserva una sola venta por solicitud.
            DB::table('users')->where('id',$actor->id)->lockForUpdate()->first();
            $previous = DB::table('sales')->where(['user_id'=>$actor->id,'request_id'=>$data['request_id']])->value('id');
            if ($previous) {
                return (int) $previous;
            }
            Store::location($location);
            $cash = Cash::open($location);
            $method = DB::table('payment_methods')->where('active',true)->lockForUpdate()->find($data['payment_method_id']);
            if (!$method) {
                Store::fail('Selecciona un método de pago activo.', 'payment_method_id');
            }
            $items = [];
            $subtotal = $promotions = $cost = 0;
            $lines = collect($data['items'])->sortBy('product_id');
            foreach ($lines as $line) {
                $product = DB::table('products')->where('active',true)->lockForUpdate()->find($line['product_id']);
                if (!$product) {
                    Store::fail('Una de las prendas ya no está activa.', 'items');
                }
                $stock = Stock::lock($location,$product->id);
                $quantity = (int) $line['quantity'];
                if (Stock::available($stock) < $quantity) {
                    Store::fail('Stock insuficiente para '.$product->name.'.', 'items');
                }
                $price = (int) ($line['unit_price'] ?? $product->price);
                if ($price < ($product->min_price ?? $product->price) || $price > ($product->max_price ?? $product->price)) {
                    Store::fail('El precio de '.$product->name.' está fuera del rango autorizado.', 'items');
                }
                $gross = $price * $quantity;
                $promo = $this->roundRatio($gross * $product->promo_percent, 100);
                $subtotal += $gross;
                $promotions += $promo;
                $cost += $product->cost * $quantity;
                $items[] = ['product_id'=>$product->id,'sku'=>$product->sku,
                    'name'=>implode(' · ',[$product->name,$product->size,$product->color]),'quantity'=>$quantity,'unit_price'=>$price,
                    'unit_cost'=>$product->cost,'promo_percent'=>$product->promo_percent,'total'=>$gross - $promo];
                Stock::update($stock,-$quantity);
            }
            $base = $subtotal - $promotions;
            $manual = match ($data['discount_type'] ?? 'none') {
                'percent' => $this->roundRatio($base * ($data['discount_value'] ?? 0), 100),
                'fixed' => (int) ($data['discount_value'] ?? 0),
                default => 0,
            };
            if ($manual >= $base) {
                Store::fail('El descuento debe dejar un total mayor que cero.', 'discount_value');
            }
            $total = $base - $manual;
            $customer = $this->customer($data['customer'] ?? null, $data['kind'], $total);
            $customerId = null;
            if ($customer) {
                DB::table('customers')->upsert([$customer],['doc_type','document'],['name','address']);
                $customerId = DB::table('customers')->where(['doc_type'=>$customer['doc_type'],'document'=>$customer['document']])->value('id');
            }
            $sale = DB::table('sales')->insertGetId([
                'request_id'=>$data['request_id'],'user_id'=>$actor->id,'location_id'=>$location,'cash_session_id'=>$cash->id,
                'payment_method_id'=>$method->id,'payment_name'=>$method->name,'is_cash'=>$method->cash,'kind'=>$data['kind'],
                'customer_id'=>$customerId,'customer_snapshot'=>$customer ? json_encode($customer,JSON_THROW_ON_ERROR) : null,
                'subtotal'=>$subtotal,'discount'=>$manual + $promotions,'total'=>$total,'cost'=>$cost,
            ]);
            $remaining = $manual;
            $unallocated = $base;
            $rate = (int) config('store.fiscal_rate');
            foreach ($items as $item) {
                $part = $unallocated ? BigInteger::of($item['total'])->multipliedBy($remaining)
                    ->plus(intdiv($unallocated,2))->quotient($unallocated)->toInt() : 0;
                $unallocated -= $item['total'];
                $remaining -= $part;
                $item['total'] -= $part;
                if ($data['kind'] !== 'note' && $item['total'] === 0) {
                    Store::fail('El descuento deja una línea en cero. Reduce el descuento o ajusta la promoción.');
                }
                $item['taxable'] = $this->roundRatio($item['total'] * 100, $rate + 100);
                $item['igv'] = $item['total'] - $item['taxable'];
                DB::table('sale_items')->insert($item + ['sale_id'=>$sale]);
                Stock::log($actor->id,$location,$item['product_id'],-$item['quantity'],'sale',$sale);
            }
            if ($data['kind'] !== 'note') {
                Fiscal::create($sale,$data['kind']);
            }
            Store::audit($r,'sale.registered',['id'=>$sale,'total'=>$total],$location);
            return $sale;
        },5);
    }

    public function reverse(Request $r, int $id, string $reason): array
    {
        return DB::transaction(function () use ($r,$id,$reason) {
            $sale = DB::table('sales')->lockForUpdate()->find($id);
            abort_unless($sale,404);
            if ($sale->cancelled_at) {
                return ['state'=>'cancelled'];
            }
            Store::location($sale->location_id);
            $cash = Cash::open($sale->location_id);
            $documents = DB::table('fiscal_documents')->where('sale_id',$id)->lockForUpdate()->get()->keyBy('kind');
            $credit = $documents->get('credit');
            $base = $documents->get($sale->kind);
            if (!$credit && now()->gt(now()->parse($sale->created_at)->addMinutes(DB::table('settings')->where('id',1)->value('correction_minutes')))) {
                Store::fail('Terminó el plazo interno para corregir esta venta.');
            }
            if ($base && in_array($base->status,['processing','pending','uncertain'],true)) {
                Store::fail('Consulta el estado del comprobante antes de corregir la venta.');
            }
            if ($base?->status === 'accepted' && $credit?->status !== 'accepted') {
                $creditId = $credit?->id ?? Fiscal::create($id,'credit',$base,$reason);
                if (!$credit) {
                    Store::audit($r,'sale.credit_requested',['id'=>$id,'document_id'=>$creditId],$sale->location_id);
                }
                return ['state'=>$credit?->status ?? 'ready','credit_id'=>$creditId];
            }
            if ($base && in_array($base->status,['ready','demo'],true)) {
                DB::table('fiscal_documents')->where('id',$base->id)->update(['status'=>'cancelled']);
            }
            if ($sale->is_cash && Cash::summary($cash)['expected'] < $sale->total) {
                Store::fail('No hay efectivo suficiente para registrar la devolución.');
            }
            if ($sale->is_cash && (int) $cash->id !== (int) $sale->cash_session_id) {
                DB::table('cash_entries')->insert(['cash_session_id'=>$cash->id,'user_id'=>Store::user($r)->id,
                    'kind'=>'outflow','amount'=>$sale->total,'reason'=>"Devolución de la venta #{$id}"]);
            }
            $items = DB::table('sale_items')->where('sale_id',$id)->orderBy('product_id')->get();
            foreach ($items as $item) {
                $stock = Stock::lock($sale->location_id,$item->product_id);
                Stock::update($stock,$item->quantity);
                Stock::log(Store::user($r)->id,$sale->location_id,$item->product_id,$item->quantity,'reversal',$id,$reason);
            }
            DB::table('sales')->where('id',$id)->update(['cancelled_at'=>now(),'cancelled_by'=>Store::user($r)->id,'cancel_reason'=>$reason]);
            Store::audit($r,'sale.cancelled',['id'=>$id,'reason'=>$reason],$sale->location_id);
            return ['state'=>'cancelled'];
        },5);
    }

    private function customer(?array $data, string $kind, int $total): ?array
    {
        $type = $data['doc_type'] ?? null;
        if ($kind === 'invoice' && $type !== 'ruc') {
            Store::fail('La factura requiere RUC y razón social.', 'customer');
        }
        if ($kind === 'receipt' && $total > 70000 && !$type) {
            Store::fail('Para esta boleta registra el documento del cliente.', 'customer');
        }
        if (!$type) {
            return null;
        }
        $pattern = ['dni'=>'/^[0-9]{8}$/D','ruc'=>'/^[0-9]{11}$/D','ce'=>'/^[A-Z0-9]{5,12}$/D','passport'=>'/^[A-Z0-9]{5,15}$/D'][$type];
        if (empty($data['name']) || !preg_match($pattern, strtoupper($data['document'] ?? ''))) {
            Store::fail('Registra un nombre y un número de documento válido.', 'customer');
        }
        return ['doc_type'=>$type,'document'=>strtoupper($data['document']),'name'=>$data['name'],'address'=>$data['address'] ?? null];
    }

    private function roundRatio(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator,2), $denominator);
    }
}
