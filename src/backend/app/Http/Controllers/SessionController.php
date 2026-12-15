<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class SessionController
{
    public function login(Request $r)
    {
        $data = $r->validate(['email'=>'required|email|max:190','password'=>'required|string|max:72']);
        $email = Str::lower($data['email']);
        $key = 'login:'.hash('sha256', $email.'|'.$r->ip());
        return RateLimiter::attempt($key, 6, function () use ($r, $data, $email) {
            $user = User::where('email', $email)->first();
            if (!$user?->active || !Hash::check($data['password'], $user->password)) {
                Store::audit($r, 'access.failed', ['identifier'=>hash_hmac('sha256', $email, config('app.key'))]);
                return response()->json(['message'=>'El correo o la contraseña son incorrectos.'], 422);
            }
            $marker = Str::random(64);
            $user->update(['session_marker'=>$marker]);
            $r->session()->regenerate();
            $r->session()->put(['employee_id'=>$user->id,'employee_marker'=>$marker]);
            $r->session()->forget('location');
            $r->attributes->set('actor', $user);
            $r->attributes->set('permissions', $user->manager() ? Store::PERMISSIONS : json_decode(
                DB::table('roles')->where('active',true)->where('id',$user->role_id)->value('permissions') ?? '[]', true
            ));
            $locations = $this->locations($user);
            if (!$user->manager() && $locations->count() === 1) {
                $r->session()->put('location', (int) $locations->first()->id);
            }
            Store::audit($r, 'access.login');
            return $this->show($r);
        }, 60) ?: response()->json(['message'=>'Demasiados intentos. Espera un minuto.'],429);
    }

    public function show(Request $r): array
    {
        $user = Store::user($r);
        return ['user'=>$user, 'locations'=>$this->locations($user), 'location_id'=>Store::station($r),
            'permissions'=>$r->attributes->get('permissions', [])];
    }

    public function station(Request $r)
    {
        $id = (int) $r->validate(['location_id'=>'required|integer|min:1'])['location_id'];
        abort_unless($this->locations(Store::user($r))->contains(fn ($item) => (int) $item->id === $id), 403, 'Puesto no autorizado.');
        $r->session()->put('location', $id);
        Store::audit($r, 'access.station', [], $id);
        return $this->show($r);
    }

    public function password(Request $r)
    {
        $data = $r->validate(['current_password'=>'required|string|max:72','password'=>'required|string|min:12|max:64|confirmed|different:current_password']);
        $user = Store::user($r);
        if (!Hash::check($data['current_password'], $user->password)) {
            Store::fail('La contraseña actual es incorrecta.', 'current_password');
        }
        if (strlen($data['password']) > 72) {
            Store::fail('La contraseña excede 72 bytes.', 'password');
        }
        $user->update(['password'=>Hash::make($data['password']),'must_change_password'=>false]);
        $r->session()->regenerate();
        Store::audit($r, 'access.password');
        return $this->show($r);
    }

    public function logout(Request $r)
    {
        $user = Store::user($r);
        User::whereKey($user->id)->where('session_marker', $r->session()->get('employee_marker'))->update(['session_marker'=>null]);
        Store::audit($r, 'access.logout');
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return ['ok'=>true];
    }

    private function locations(User $user)
    {
        return DB::table('locations')->where('active',true)
            ->when(!$user->manager(), fn ($q) => $q->whereIn('id',DB::table('user_locations')->where('user_id',$user->id)->select('location_id')))
            ->orderBy('name')->get(['id','name','address']);
    }
}
