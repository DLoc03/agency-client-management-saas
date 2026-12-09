<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('milestones', function (Blueprint $table) {
            // PM-set progress override (BE-021, FE-038 Part 4 item 5,
            // DEC-039): when present, the Client Portal shows this
            // percent for the milestone instead of the task-derived
            // one. NULL means "compute from tasks" — the historical
            // behaviour, unchanged.
            $table->unsignedTinyInteger('manual_progress_percent')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('milestones', function (Blueprint $table) {
            $table->dropColumn('manual_progress_percent');
        });
    }
};
