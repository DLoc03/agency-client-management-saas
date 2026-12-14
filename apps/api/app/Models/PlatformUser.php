<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Platform account (BE-022, DEC-040): operates the platform itself from
 * the Platform Console realm — manages agencies across tenants behind
 * the dedicated `platform` guard. Not an identity: no memberships, no
 * tenant context. Tokens carry the single `platform` ability and no
 * agency/membership binding (both stay NULL on the token row).
 *
 * Inside the realm, access is RBAC by role (config/platform_rbac.php,
 * the DEC-018 pattern): the role decides which permission-gated spaces
 * of the console the account may enter. `super_admin` is the top role
 * and implicitly holds every platform permission.
 */
class PlatformUser extends Authenticatable
{
    use HasApiTokens;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_PLATFORM_ADMIN = 'platform_admin';

    public const ROLE_CUSTOMER_SERVICE = 'customer_service';

    /** @var string[] */
    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_PLATFORM_ADMIN,
        self::ROLE_CUSTOMER_SERVICE,
    ];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active', 'avatar_path'];

    protected $hidden = ['password', 'avatar_path'];

    protected $attributes = [
        'role' => self::ROLE_SUPER_ADMIN,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Effective permission codes for the account's role (DEC-040). The
     * Super Admin role holds every platform permission, mirroring how
     * the Agency Owner holds every agency permission (DEC-005/018).
     *
     * @return string[]
     */
    public function permissions(): array
    {
        if ($this->role === self::ROLE_SUPER_ADMIN) {
            return config('platform_rbac.permissions');
        }

        return config("platform_rbac.roles.{$this->role}", []);
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Deactivate the account and revoke every live session immediately
     * (DEC-040): login is refused while `is_active` is false, and no
     * previously issued token survives the deactivation.
     */
    public function deactivate(): void
    {
        $this->forceFill(['is_active' => false])->save();
        $this->tokens()->delete();
    }
}
