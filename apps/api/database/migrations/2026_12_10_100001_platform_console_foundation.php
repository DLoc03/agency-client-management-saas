<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform Console foundation (BE-022, DEC-040): the system-admin
 * realm is renamed to the platform realm. `super_admins` becomes
 * `platform_users` and gains the RBAC columns `role` (existing
 * accounts become `super_admin`, the top role) and `is_active`.
 *
 * No foreign key references this table (`agencies.locked_by` is a
 * plain audit id without FK), so the rename is a plain table rename.
 * Existing Sanctum tokens are re-pointed at the new model class so
 * they stay resolvable; they still carry the old `super_admin`
 * ability, which the renamed routes no longer accept — one re-login
 * is expected after this migration (DEC-040).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('super_admins', 'platform_users');

        Schema::table('platform_users', function (Blueprint $table) {
            $table->string('role')->default('super_admin')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
        });

        DB::table('personal_access_tokens')
            ->where('tokenable_type', 'App\\Models\\SuperAdmin')
            ->update(['tokenable_type' => 'App\\Models\\PlatformUser']);
    }

    public function down(): void
    {
        DB::table('personal_access_tokens')
            ->where('tokenable_type', 'App\\Models\\PlatformUser')
            ->update(['tokenable_type' => 'App\\Models\\SuperAdmin']);

        Schema::table('platform_users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active']);
        });

        Schema::rename('platform_users', 'super_admins');
    }
};
