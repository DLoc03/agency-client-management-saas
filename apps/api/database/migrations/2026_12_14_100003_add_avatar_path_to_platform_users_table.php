<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FE-053: profile picture for platform accounts (PO request
 * 2026-12-14), mirroring the identity avatar from FE-052. Platform
 * accounts are their own realm/table, so the column lives here; only
 * the private storage path is kept and it is never exposed through
 * the API — the image streams through the authenticated endpoint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('platform_users', function (Blueprint $table) {
            $table->dropColumn('avatar_path');
        });
    }
};
