<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminController
{
    public function lookups(string $resource)
    {
        return DB::table($this->table($resource))->orderBy('name')->limit(1000)->get();
    }

    public function saveLookup(Request $r, string $resource, ?int $id = null): array
    {
        $table = $this->table($resource);
        $data = $r->validate(['active'=>'required|boolean'] + match ($resource) {
            'locations'=>['name'=>'required|string|max:80|unique:locations,name'.($id ? ','.$id : ''),
                'address'=>'nullable|string|max:180','camera_url'=>'nullable|string|max:1000'],
            'payments'=>['name'=>'required|string|max:80|unique:payment_methods,name'.($id ? ','.$id : ''),'cash'=>'required|boolean'],
            'providers'=>['name'=>'required|string|max:120','document'=>'nullable|string|max:18',
                'contact'=>'nullable|string|max:180','notes'=>'nullable|string|max:500'],
            'attributes'=>['name'=>'required|string|max:80','kind'=>'required|in:category,size,color,model,material,season'],
            'roles'=>['name'=>'required|string|max:80|unique:roles,name'.($id ? ','.$id : ''),'permissions'=>'present|array|max:4',
                'permissions.*'=>'required|distinct|in:'.implode(',',Store::PERMISSIONS)],
        });
        if ($resource === 'locations') {
            $data['camera_url'] = Store::https($data['camera_url'] ?? null);
        }
        if ($resource === 'roles') {
            $data['permissions'] = json_encode($data['permissions'], JSON_THROW_ON_ERROR);
        }
        return DB::transaction(function () use ($r,$resource,$table,$id,$data) {
            if ($resource === 'attributes' && DB::table($table)->where(['name'=>$data['name'],'kind'=>$data['kind']])
                ->when($id,fn ($q) => $q->where('id','<>',$id))->exists()) {
                Store::fail('Este atributo ya existe.','name');
            }
            if ($id) {
                abort_unless(DB::table($table)->lockForUpdate()->find($id),404);
                if ($resource === 'locations' && !$data['active']) {
                    if (DB::table('cash_sessions')->where('open_location',$id)->exists()
                        || DB::table('transfers')->whereIn('state',['sent','requested'])->where(fn ($q) => $q->where('from_id',$id)->orWhere('to_id',$id))->exists()) {
                        Store::fail('Cierra la caja y resuelve los traslados pendientes antes de desactivar el puesto.');
                    }
                }
                DB::table($table)->where('id',$id)->update($data);
            } else {
                $id = DB::table($table)->insertGetId($data);
            }
            Store::audit($r,$resource.'.saved',['id'=>$id]);
            return ['id'=>$id];
        },4);
    }

    public function users(Request $r): array
    {
        $f = Store::filters($r);
        $users = User::query()->where('role','<>','superadmin')->orderBy('name')
            ->when(!empty($f['location_id']),fn ($q) => $q->whereIn('id',DB::table('user_locations')->where('location_id',$f['location_id'])->select('user_id')))
            ->when(!empty($f['q']),fn ($q) => $q->where(fn ($w) => $w->where('name','like','%'.$f['q'].'%')->orWhere('email','like','%'.$f['q'].'%')))
            ->limit(1000)->get();
        $assignments = DB::table('user_locations')->whereIn('user_id',$users->pluck('id'))->get()->groupBy('user_id');
        return $users->map(fn ($u) => $u->toArray() + ['locations'=>($assignments->get($u->id) ?? collect())->pluck('location_id')])->all();
    }

    public function saveUser(Request $r, ?int $id = null): array
    {
        $data = $r->validate(['name'=>'required|string|max:100','email'=>'required|email|max:190|unique:users,email'.($id ? ','.$id : ''),
            'role'=>'required|in:admin,seller','role_id'=>'required_if:role,seller|nullable|integer|exists:roles,id',
            'locations'=>'required_if:role,seller|array|max:50','locations.*'=>'required|integer|distinct|exists:locations,id',
            'active'=>'required|boolean','reset_password'=>'nullable|boolean']);
        $locations = $data['locations'] ?? [];
        $temporary = !$id || !empty($data['reset_password']) ? Str::password(18, symbols:false) : null;
        unset($data['locations'],$data['reset_password']);
        if ($data['role'] === 'admin') {
            $data['role_id'] = null;
        }
        if ($temporary) {
            $data += ['password'=>Hash::make($temporary),'must_change_password'=>true];
        }
        $data['email'] = Str::lower($data['email']);
        $data['session_marker'] = null;
        return DB::transaction(function () use ($r,$data,$id,$temporary,$locations) {
            if ($id) {
                $user = User::where('role','<>','superadmin')->lockForUpdate()->findOrFail($id);
                $user->update($data);
            } else {
                $user = User::create($data);
            }
            DB::table('user_locations')->where('user_id',$user->id)->delete();
            foreach ($locations as $location) {
                DB::table('user_locations')->insert(['user_id'=>$user->id,'location_id'=>$location]);
            }
            Store::audit($r,'staff.saved',['id'=>$user->id,'role'=>$user->role,'active'=>$user->active]);
            return ['id'=>$user->id,'temporary_password'=>$temporary];
        },4);
    }

    public function audit(Request $r)
    {
        $f = Store::filters($r);
        $q = DB::table('audit_log as a')->leftJoin('users as u','u.id','=','a.user_id')->leftJoin('locations as l','l.id','=','a.location_id');
        Store::dates($q,$f,'a.created_at');
        foreach (['location_id','user_id'] as $field) {
            if (!empty($f[$field])) {
                $q->where('a.'.$field,$f[$field]);
            }
        }
        if (!empty($f['q'])) {
            $q->where('action','like','%'.$f['q'].'%');
        }
        return $q->orderByDesc('a.id')->paginate(40,['a.*','u.name as actor','l.name as location']);
    }

    public function cameras()
    {
        return DB::table('locations')->where('active',true)->whereNotNull('camera_url')->orderBy('name')->get(['id','name','camera_url']);
    }

    private function table(string $resource): string
    {
        return ['locations'=>'locations','payments'=>'payment_methods','providers'=>'providers','attributes'=>'attributes','roles'=>'roles'][$resource] ?? abort(404);
    }
}
