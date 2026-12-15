<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreSession
{
    public function handle(Request $request, Closure $next, ?string $capability = null)
    {
        $user = User::find($request->session()->get('employee_id'));
        if (!$user?->active || !$user->session_marker
            || !hash_equals($user->session_marker, (string) $request->session()->get('employee_marker'))) {
            $request->session()->invalidate();
            abort(401, 'Inicia sesión para continuar.');
        }

        $request->attributes->set('actor', $user);
        $role = $user->role === 'seller' ? DB::table('roles')->where('active',true)->find($user->role_id) : null;
        $permissions = $role ? json_decode($role->permissions, true, 512, JSON_THROW_ON_ERROR) : [];
        $request->attributes->set('permissions', $user->manager() ? Store::PERMISSIONS : $permissions);
        $location = Store::station($request);
        if ($location && (!DB::table('locations')->where('active',true)->where('id',$location)->exists()
            || (!$user->manager() && !DB::table('user_locations')->where(['user_id'=>$user->id,'location_id'=>$location])->exists()))) {
            $request->session()->forget('location');
        }

        if ($user->must_change_password && !$request->routeIs('session.show','session.logout','session.password')) {
            abort(403, 'Cambia tu contraseña temporal para continuar.');
        }
        $allowed = match ($capability) {
            null => true,
            'superadmin' => $user->role === 'superadmin',
            'manager' => $user->manager(),
            default => $user->manager() || in_array($capability, $permissions, true),
        };
        abort_unless($allowed, 403, 'Tu rol no tiene acceso a esta operación.');
        return $next($request);
    }
}
