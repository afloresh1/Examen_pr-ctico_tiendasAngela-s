<?php

use App\Models\User;
use App\Services\Fiscal;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('angela:admin {email} {--name=Superadministrador}', function () {
    $email = Str::lower($this->argument('email'));
    if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $this->error('Correo inválido.');
        return 1;
    }
    $password = $this->secret('Contraseña de al menos 12 caracteres');
    if (!is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72) {
        $this->error('Usa de 12 caracteres a 72 bytes.');
        return 1;
    }
    if (User::where('email',$email)->exists()) {
        $this->error('Este correo está en uso.');
        return 1;
    }
    User::create(['name'=>$this->option('name'),'email'=>$email,'role'=>'superadmin','password'=>Hash::make($password),'must_change_password'=>false]);
    $this->info('Superadministrador creado.');
    return 0;
})->purpose('Crear la primera cuenta administradora desde la consola local.');

Artisan::command('angela:fiscal', function () {
    if (Fiscal::configured()) {
        DB::table('fiscal_documents')->where('mode','nubefact')->where(function ($q) {
            $q->where(fn ($w) => $w->whereIn('status',['ready','pending','uncertain'])
                ->where(fn ($w) => $w->whereNull('checked_at')->orWhere('checked_at','<',now()->subMinutes(2))))
                ->orWhere(fn ($w) => $w->where('status','processing')->where('checked_at','<',now()->subMinutes(5)));
        })->orderByRaw("CASE WHEN status = 'ready' THEN 0 ELSE 1 END")->orderBy('checked_at')->orderBy('id')
            ->limit(20)->pluck('id')->each(fn ($id) => Fiscal::process((int) $id));
    }
})->purpose('Procesar boletas, facturas y notas de crédito pendientes.');

Schedule::command('angela:fiscal')->everyMinute()->withoutOverlapping(10);
