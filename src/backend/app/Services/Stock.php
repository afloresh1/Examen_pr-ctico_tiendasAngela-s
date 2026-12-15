<?php

namespace App\Services;

use App\Support\Store;
use Illuminate\Support\Facades\DB;

class Stock
{
    public static function lock(int $location, int $product): object
    {
        $key = ['location_id'=>$location,'product_id'=>$product];
        DB::table('stock')->insertOrIgnore($key);
        return DB::table('stock')->where($key)->lockForUpdate()->first();
    }

    public static function available(object $stock): int
    {
        return $stock->quantity - $stock->reserved;
    }

    public static function update(object $stock, int $change, int $reserveChange = 0): void
    {
        $physical = $stock->quantity + $change;
        $reserved = $stock->reserved + $reserveChange;
        if ($reserved < 0 || $physical < $reserved) {
            Store::fail('Stock insuficiente para completar la operación.', 'stock');
        }
        DB::table('stock')->where(['location_id'=>$stock->location_id,'product_id'=>$stock->product_id])
            ->update(['quantity'=>$physical,'reserved'=>$reserved]);
    }

    public static function log(int $actor, int $location, int $product, int $change, string $type, ?int $ref = null, ?string $reason = null): void
    {
        DB::table('stock_movements')->insert([
            'user_id'=>$actor,'location_id'=>$location,'product_id'=>$product,'change_units'=>$change,
            'kind'=>$type,'reference_id'=>$ref,'reason'=>$reason,
        ]);
    }
}
