<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            // Lock metadata (BE-016, docs/SYSTEM_ADMIN_CONTRACT.md D3):
            // the Super Admin who locked the agency and when. No FK —
            // super_admins is a separate system table and the id is an
            // audit reference, not a tenant relationship. Both columns
            // are NULL while the agency is unlocked.
            $table->unsignedBigInteger('locked_by')->nullable();
            $table->timestamp('locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn(['locked_by', 'locked_at']);
        });
    }
};
