<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * BI-3 approval operations (BE-042, DEC-044): cohort queries
     * filter approval_requests by agency + sent date. Measured on
     * MySQL 8 with 30,000 seeded requests before adding: without
     * this index the cohort range rides the (agency_id, project_id)
     * index with ~11% filtering plus filesort; with it the plan is
     * a clean range scan on (agency_id, created_at). Index-only,
     * explicit short name (MySQL 64-char limit), resumable guard
     * like the AP-2 migration.
     */
    public function up(): void
    {
        $indexes = DB::connection()->getDriverName() === 'mysql'
            ? collect(DB::select(
                "SELECT INDEX_NAME AS name FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'approval_requests'"
            ))->pluck('name')->all()
            : [];
        if (! in_array('ar_agency_created_idx', $indexes, true)) {
            try {
                Schema::table('approval_requests', function (Blueprint $table) {
                    $table->index(['agency_id', 'created_at'], 'ar_agency_created_idx');
                });
            } catch (Throwable) {
                // Index already exists (resumed partial run).
            }
        }
    }

    public function down(): void
    {
        try {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->dropIndex('ar_agency_created_idx');
            });
        } catch (Throwable) {
            // Index already gone.
        }
    }
};
