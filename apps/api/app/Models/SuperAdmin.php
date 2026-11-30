<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * System account (BE-003, DEC-033): operates the platform itself —
 * manages agencies across tenants behind the dedicated `super_admin`
 * guard. Not an identity: no memberships, no tenant context. Tokens
 * carry the single `super_admin` ability and no agency/membership
 * binding (both stay NULL on the token row).
 */
class SuperAdmin extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
