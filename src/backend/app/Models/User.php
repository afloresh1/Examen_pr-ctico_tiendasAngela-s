<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['password', 'session_marker'];
    protected $casts = ['active' => 'boolean', 'must_change_password' => 'boolean'];

    public function manager(): bool
    {
        return $this->role !== 'seller';
    }
}
