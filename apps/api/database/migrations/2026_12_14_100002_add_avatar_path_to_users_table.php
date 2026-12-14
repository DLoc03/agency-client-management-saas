<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FE-052: profile picture for the identity (PO request 2026-12-14).
 * The avatar belongs to the user identity, not to any membership —
 * the same discipline as locale/name (DEC-035). Only the private
 * storage path is kept here; it is never exposed through the API,
 * clients stream the image through their authenticated endpoint
 * (same pattern as the agency logo, BE-021).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('avatar_path');
        });
    }
};
