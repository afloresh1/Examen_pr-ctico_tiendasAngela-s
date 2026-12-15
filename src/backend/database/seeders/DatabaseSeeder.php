<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!config('store.demo_data')) {
            return;
        }
        DB::transaction(function () {
            foreach ([
                ['A-BL-001','Blusa Alba','Blusa de caída ligera con cuello camisero.','Blusas','M','Crema',6900,3100,10,'/media/blusa.webp'],
                ['A-PA-002','Pantalón Oliva','Pantalón recto de tiro alto.','Pantalones','S','Oliva',8900,3900,0,'/media/pantalon.webp'],
                ['A-VE-003','Vestido Siena','Vestido midi con cinturón de tela.','Vestidos','M','Terracota',12900,6100,0,'/media/vestido.webp'],
                ['A-CA-004','Cárdigan Nube','Tejido suave de corte relajado.','Tejidos','L','Arena',9900,4400,15,'/media/cardigan.webp'],
            ] as [$sku,$name,$description,$category,$size,$color,$price,$cost,$promo_percent,$image]) {
                foreach (['category','size','color'] as $kind) {
                    DB::table('attributes')->insertOrIgnore(['kind'=>$kind,'name'=>$$kind]);
                }
                if (DB::table('products')->where('sku',$sku)->exists()) {
                    continue;
                }
                $id = DB::table('products')->insertGetId(compact('sku','name','description','category','size','color','price','cost','promo_percent','image')
                    + ['min_price'=>$price-500,'max_price'=>$price+500,'featured_size'=>$size === 'M']);
                $user = DB::table('users')->where('role','superadmin')->value('id');
                foreach ([1=>12,2=>6,3=>3] as $location=>$units) {
                    DB::table('stock')->insert(['product_id'=>$id,'location_id'=>$location,'quantity'=>$units]);
                    if ($user) {
                        \App\Services\Stock::log($user,$location,$id,$units,'entry',null,'Inventario de demostración');
                    }
                }
            }
        });
    }
}
