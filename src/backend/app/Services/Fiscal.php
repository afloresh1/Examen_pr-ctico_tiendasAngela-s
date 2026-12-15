<?php

namespace App\Services;

use App\Support\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class Fiscal
{
    public static function create(int $sale, string $kind, ?object $base = null, ?string $reason = null): int
    {
        $mode = $base?->mode ?? config('store.fiscal_mode');
        if (!in_array($mode,['demo','nubefact'],true)) {
            Store::fail('El modo de facturación configurado no es válido.');
        }
        if ($mode === 'nubefact' && !self::configured()) {
            Store::fail('Faltan la ruta o el token de NubeFact.');
        }
        $key = $base ? 'credit_'.$base->kind : $kind;
        $series = strtoupper((string) config('store.fiscal_series.'.$key));
        $prefix = in_array($key,['invoice','credit_invoice'],true) ? 'F' : 'B';
        if (!preg_match('/^'.$prefix.'[0-9A-Z]{3}$/D',$series)) {
            Store::fail('La serie de facturación configurada no es válida.');
        }
        DB::table('sequences')->insertOrIgnore(['series'=>$series,'last_number'=>config('store.sequence_base.'.$key)]);
        $previous = (int) DB::table('sequences')->where('series',$series)->lockForUpdate()->value('last_number');
        $number = $previous + 1;
        DB::table('sequences')->where('series',$series)->update(['last_number'=>$number]);
        return DB::table('fiscal_documents')->insertGetId(['sale_id'=>$sale,'kind'=>$kind,'series'=>$series,'number'=>$number,
            'mode'=>$mode,'status'=>$mode === 'demo' ? 'demo' : 'ready','base_document_id'=>$base?->id,'reason'=>$reason]);
    }

    public static function configured(): bool
    {
        $url = parse_url((string) config('store.nubefact_url'));
        return config('store.fiscal_mode') === 'nubefact' && (bool) config('store.nubefact_token')
            && ($url['scheme'] ?? '') === 'https' && ($url['host'] ?? '') === 'api.nubefact.com'
            && !isset($url['user']) && !isset($url['pass']) && (!isset($url['port']) || $url['port'] === 443)
            && str_starts_with($url['path'] ?? '', '/api/v1/');
    }

    public static function process(int $id): void
    {
        $doc = DB::transaction(function () use ($id) {
            $doc = DB::table('fiscal_documents')->lockForUpdate()->find($id);
            if (!$doc || $doc->mode !== 'nubefact' || !in_array($doc->status,['ready','pending','uncertain','processing'],true) || !self::configured()) {
                return null;
            }
            if ($doc->checked_at && now()->parse($doc->checked_at)->gt(now()->subMinutes($doc->status === 'processing' ? 5 : 1))) {
                return null;
            }
            DB::table('fiscal_documents')->where('id',$id)->update(['status'=>'processing','checked_at'=>now(),'attempts'=>$doc->attempts + 1]);
            return $doc;
        },3);
        if (!$doc) {
            return;
        }

        try {
            $sending = $doc->status === 'ready';
            $keys = ['tipo_de_comprobante'=>self::type($doc->kind),'serie'=>$doc->series,'numero'=>$doc->number];
            $payload = $sending
                ? ['operacion'=>'generar_comprobante'] + $keys + self::payload($doc)
                : ['operacion'=>'consultar_comprobante'] + $keys;
            $response = Http::asJson()->acceptJson()->connectTimeout(6)->timeout(18)->withOptions(['allow_redirects'=>false])
                ->withHeaders(['Authorization'=>'Token token="'.config('store.nubefact_token').'"'])
                ->post(config('store.nubefact_url'),$payload);
            $body = $response->json();
            $result = ['status'=>'uncertain','message'=>'Resultado sin confirmar. Se consultará por serie y número.'];
            if (is_array($body) && $response->successful() && array_key_exists('aceptada_por_sunat',$body)) {
                $accepted = filter_var($body['aceptada_por_sunat'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $code = trim((string) ($body['sunat_responsecode'] ?? ''));
                $result = [
                    'status'=>$accepted === true ? 'accepted' : ($accepted === false && ctype_digit($code) && (int) $code >= 2000 && (int) $code < 4000 ? 'rejected' : 'pending'),
                    'message'=>mb_substr((string) ($body['sunat_description'] ?? $body['sunat_note'] ?? ''),0,500),
                    'pdf_url'=>self::link($body['enlace_del_pdf'] ?? null),'xml_url'=>self::link($body['enlace_del_xml'] ?? null),
                    'cdr_url'=>self::link($body['enlace_del_cdr'] ?? null),
                ];
            } elseif (is_array($body) && isset($body['errors']) && is_scalar($body['errors'])) {
                $result['message'] = mb_substr((string) $body['errors'],0,500);
                // Un rechazo de autenticación no implica que el comprobante exista.
                if ($sending && in_array($response->status(),[401,403],true)) {
                    $result['status'] = 'ready';
                }
            }
        } catch (Throwable $e) {
            $result = ['status'=>'uncertain','message'=>'Conexión interrumpida. Se consultará el mismo comprobante.'];
        }
        DB::table('fiscal_documents')->where(['id'=>$id,'status'=>'processing','attempts'=>$doc->attempts + 1])->update($result);
    }

    public static function payload(object $doc): array
    {
        $sale = DB::table('sales')->find($doc->sale_id);
        $customer = json_decode($sale->customer_snapshot ?? 'null',true) ?? [];
        $items = DB::table('sale_items')->where('sale_id',$sale->id)->orderBy('id')->get();
        $money = fn ($amount) => number_format($amount / 100, 2, '.', '');
        $data = [
            'sunat_transaction'=>1, 'cliente_tipo_de_documento'=>['dni'=>'1','ruc'=>'6','ce'=>'4','passport'=>'7'][$customer['doc_type'] ?? ''] ?? '-',
            'cliente_numero_de_documento'=>$customer['document'] ?? '-', 'cliente_denominacion'=>$customer['name'] ?? 'Cliente varios',
            'cliente_direccion'=>$customer['address'] ?? '', 'fecha_de_emision'=>now()->parse($doc->issued_at)->format('d-m-Y'),
            'moneda'=>1,'porcentaje_de_igv'=>config('store.fiscal_rate'),'total_gravada'=>$money($items->sum('taxable')),
            'total_igv'=>$money($items->sum('igv')),'total'=>$money($sale->total),
            'enviar_automaticamente_a_la_sunat'=>true,'enviar_automaticamente_al_cliente'=>false,
            'items'=>$items->map(fn ($item) => [
                'unidad_de_medida'=>'NIU','codigo'=>$item->sku,'descripcion'=>$item->name,'cantidad'=>$item->quantity,
                'valor_unitario'=>number_format($item->taxable / $item->quantity / 100, 8, '.', ''),
                'precio_unitario'=>number_format($item->total / $item->quantity / 100, 8, '.', ''),
                'subtotal'=>$money($item->taxable),'tipo_de_igv'=>1,'igv'=>$money($item->igv),'total'=>$money($item->total),
            ])->all(),
        ];
        if ($doc->base_document_id) {
            $base = DB::table('fiscal_documents')->find($doc->base_document_id);
            $data += [
                'documento_que_se_modifica_tipo'=>self::type($base->kind),'documento_que_se_modifica_serie'=>$base->series,
                'documento_que_se_modifica_numero'=>$base->number,'tipo_de_nota_de_credito'=>1,'observaciones'=>$doc->reason,
            ];
        }
        return $data;
    }

    private static function type(string $kind): int
    {
        return ['invoice'=>1,'receipt'=>2,'credit'=>3][$kind];
    }

    private static function link(mixed $link): ?string
    {
        if (!is_string($link) || strlen($link) > 1000 || !str_starts_with($link,'https://')) {
            return null;
        }
        $host = strtolower(parse_url($link,PHP_URL_HOST) ?? '');
        return $host === 'nubefact.com' || str_ends_with($host,'.nubefact.com') ? $link : null;
    }
}
