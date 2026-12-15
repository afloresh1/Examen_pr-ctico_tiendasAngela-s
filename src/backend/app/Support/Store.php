<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Store
{
    public const PERMISSIONS = ['sales', 'inventory', 'transfers', 'reports'];

    public static function fail(string $message, string $field = 'operación'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function user(Request $r): \App\Models\User
    {
        return $r->attributes->get('actor');
    }

    public static function station(Request $r): ?int
    {
        $id = $r->session()->get('location');
        return $id ? (int) $id : null;
    }

    public static function location(int $id): object
    {
        $row = DB::table('locations')->lockForUpdate()->find($id);
        if (!$row || !$row->active) {
            self::fail('Selecciona un puesto activo.', 'location_id');
        }
        return $row;
    }

    public static function scope(Request $r): ?int
    {
        if (self::user($r)->manager()) {
            return $r->filled('location_id') ? (int) $r->query('location_id') : null;
        }
        return self::station($r) ?? 0;
    }

    public static function selected(Request $r): int
    {
        return self::station($r) ?? self::fail('Selecciona un puesto de trabajo.', 'location_id');
    }

    public static function audit(Request $r, string $action, array $data = [], ?int $location = null): void
    {
        DB::table('audit_log')->insert([
            'user_id' => $r->attributes->get('actor')?->id,
            'location_id' => $location ?? self::station($r),
            'action' => $action, 'detail' => json_encode($data, JSON_THROW_ON_ERROR),
        ]);
    }

    public static function filters(Request $r): array
    {
        return $r->validate([
            'location_id'=>'nullable|integer|min:1','user_id'=>'nullable|integer|min:1',
            'product_id'=>'nullable|integer|min:1','payment_method_id'=>'nullable|integer|min:1',
            'from'=>'nullable|date_format:Y-m-d', 'to'=>'nullable|date_format:Y-m-d'.($r->filled('from') ? '|after_or_equal:from' : ''),
            'q'=>'nullable|string|max:120','category'=>'nullable|string|max:80','size'=>'nullable|string|max:40',
            'color'=>'nullable|string|max:60','page'=>'nullable|integer|min:1|max:100000',
        ]);
    }

    public static function dates($query, array $filters, string $column): void
    {
        if (!empty($filters['from'])) {
            $query->where($column, '>=', $filters['from'].' 00:00:00');
        }
        if (!empty($filters['to'])) {
            $query->where($column, '<=', $filters['to'].' 23:59:59');
        }
    }

    public static function productFilters($query, array $filters, string $prefix = ''): void
    {
        foreach (['category','size','color'] as $key) {
            if (!empty($filters[$key])) {
                $query->where($prefix.$key, $filters[$key]);
            }
        }
        if (!empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($builder) => $builder->where($prefix.'name','like',$term)->orWhere($prefix.'sku','like',$term));
        }
    }

    public static function https(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        $parts = parse_url($url);
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            self::fail('Utiliza una URL HTTPS válida.', 'URL');
        }
        return $url;
    }
}
