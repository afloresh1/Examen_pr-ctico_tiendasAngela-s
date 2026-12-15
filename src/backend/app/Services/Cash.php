<?php

namespace App\Services;

use App\Support\Store;
use Illuminate\Support\Facades\DB;

class Cash
{
    public static function open(int $location): object
    {
        return DB::table('cash_sessions')->where('open_location',$location)->lockForUpdate()->first()
            ?? Store::fail('La caja de este puesto está cerrada.', 'caja');
    }

    public static function summary(object $cash): array
    {
        $sales = DB::table('sales')->where('cash_session_id',$cash->id)->whereNull('cancelled_at');
        $entries = DB::table('cash_entries')->where('cash_session_id',$cash->id)->selectRaw('kind, SUM(amount) as total')->groupBy('kind')->pluck('total','kind');
        $cashSales = (int) (clone $sales)->where('is_cash',true)->sum('total');
        $expenses = (int) ($entries['expense'] ?? 0);
        $income = (int) ($entries['income'] ?? 0);
        $outflow = (int) ($entries['outflow'] ?? 0);
        return [
            'sales'=>(int) (clone $sales)->sum('total'), 'sales_cash'=>$cashSales,'income'=>$income,'outflow'=>$outflow,
            'expenses'=>$expenses,'expected'=>$cash->expected ?? ($cash->opening + $cashSales + $income - $outflow - $expenses),
            'payments'=>$sales->selectRaw('payment_name, SUM(total) as total')->groupBy('payment_name')->get(),
        ];
    }
}
