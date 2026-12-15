<?php

namespace App\Http\Controllers;

use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController
{
    private const PUBLIC_COLUMNS = ['id','sku','name','description','category','size','color','model','material','season','image','price','promo_percent'];

    public function settings(): object
    {
        return DB::table('settings')->find(1, ['name','headline','welcome','cover','accent']);
    }

    public function publicCatalog(Request $r)
    {
        $filters = Store::filters($r);
        $query = DB::table('products')->where(['active'=>true,'public'=>true]);
        Store::productFilters($query, $filters);
        return $query->orderBy('name')->orderBy('id')->paginate(24, self::PUBLIC_COLUMNS);
    }

    public function options(Request $r): array
    {
        return [
            'payments'=>DB::table('payment_methods')->where('active',true)->orderBy('id')->get(),
            'attributes'=>DB::table('attributes')->where('active',true)->orderBy('name')->get(),
            'staff'=>Store::user($r)->manager() ? DB::table('users')->orderBy('name')->get(['id','name']) : [],
        ];
    }

    public function index(Request $r)
    {
        $filters = Store::filters($r);
        $query = DB::table('products');
        Store::productFilters($query, $filters);
        if ($station = Store::scope($r)) {
            $query->whereExists(fn ($q) => $q->from('stock')->whereColumn('product_id','products.id')->where('location_id',$station));
        }
        return $query->orderByDesc('active')->orderBy('name')->orderBy('id')->paginate(40);
    }

    public function save(Request $r, ?int $id = null): array
    {
        if ($id) {
            abort_unless(DB::table('products')->where('id',$id)->exists(),404);
        }
        $data = $r->validate([
            'sku'=>'required|string|max:40|unique:products,sku'.($id ? ','.$id : ''),
            'name'=>'required|string|max:120','description'=>'nullable|string|max:1000',
            'category'=>'required|string|max:80','size'=>'required|string|max:40','color'=>'required|string|max:60',
            'model'=>'nullable|string|max:80','material'=>'nullable|string|max:80','season'=>'nullable|string|max:80',
            'price'=>'required|integer|min:1|max:100000000','cost'=>'required|integer|min:0|max:100000000',
            'min_price'=>'nullable|integer|min:1|lte:price','max_price'=>'nullable|integer|gte:price|max:100000000',
            'promo_percent'=>'required|integer|between:0,95','threshold'=>'required|integer|between:0,65535',
            'public'=>'required|boolean','active'=>'required|boolean','featured_size'=>'required|boolean',
            'image'=>'nullable|string|max:1000','image_file'=>'nullable|file|image|mimes:jpg,jpeg,png,webp|max:5120',
            'providers'=>'nullable|array|max:100','providers.*.id'=>'required|integer|distinct|exists:providers,id',
            'providers.*.acquisition_cost'=>'required|integer|between:0,100000000',
        ]);
        $current = $id ? DB::table('products')->find($id) : null;
        $data['image'] = $this->image($r, $data['image'] ?? null, $current?->image);
        $providers = $data['providers'] ?? [];
        unset($data['image_file'], $data['providers']);
        return DB::transaction(function () use ($r,$id,$data,$providers) {
            if ($id) {
                DB::table('products')->where('id',$id)->update($data);
            } else {
                $id = DB::table('products')->insertGetId($data);
            }
            DB::table('product_providers')->where('product_id',$id)->delete();
            foreach ($providers as $p) {
                DB::table('product_providers')->insert(['product_id'=>$id,'provider_id'=>$p['id'],'acquisition_cost'=>$p['acquisition_cost']]);
            }
            Store::audit($r, 'product.saved', ['id'=>$id]);
            return ['id'=>$id];
        }, 3);
    }

    public function associations(int $id)
    {
        return DB::table('product_providers')->where('product_id',$id)->get(['provider_id as id','acquisition_cost']);
    }

    public function archive(Request $r, int $id): array
    {
        abort_unless(DB::table('products')->where('id',$id)->exists(),404);
        DB::transaction(function () use ($r,$id) {
            DB::table('products')->where('id',$id)->update(['active'=>false,'public'=>false]);
            Store::audit($r, 'product.archived', ['id'=>$id]);
        });
        return ['ok'=>true];
    }

    public function preferences(): object
    {
        return DB::table('settings')->find(1);
    }

    public function customize(Request $r): object
    {
        $data = $r->validate([
            'name'=>'required|string|max:100','headline'=>'required|string|max:120','welcome'=>'required|string|max:220',
            'accent'=>'required|regex:/^#[A-Fa-f0-9]{6}$/D','cover'=>'nullable|string|max:1000',
            'image_file'=>'nullable|file|image|mimes:jpg,jpeg,png,webp|max:5120',
            'correction_minutes'=>'required|integer|between:1,1440','stagnant_days'=>'required|integer|between:1,365',
        ]);
        $old = DB::table('settings')->where('id',1)->value('cover');
        $data['cover'] = $this->image($r, $data['cover'] ?? null, $old) ?: '/media/tienda.webp';
        unset($data['image_file']);
        DB::transaction(function () use ($r,$data) {
            DB::table('settings')->where('id',1)->update($data);
            Store::audit($r, 'settings.saved');
        });
        return $this->settings();
    }

    private function image(Request $r, ?string $url, ?string $current): ?string
    {
        if ($r->hasFile('image_file')) {
            $file = $r->file('image_file');
            $name = bin2hex(random_bytes(20)).'.'.$file->extension();
            $file->move(storage_path('app/public/media'), $name);
            return '/uploads/'.$name;
        }
        if ($url === $current || $url === '/media/tienda.webp') {
            return $url;
        }
        return Store::https($url);
    }
}
