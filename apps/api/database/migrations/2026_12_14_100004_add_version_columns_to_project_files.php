<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AP-1 file versions (DEC-042): every project file belongs to a
     * version group; existing rows become version 1 of their own
     * group (group id = the row id). The current version is derived
     * at read time (highest surviving version_number), so deleting
     * the newest version simply resurfaces the previous one.
     * Index names are explicit and short (MySQL 64-char limit).
     */
    public function up(): void
    {
        if (! Schema::hasColumn('project_files', 'version_group_id')) {
            Schema::table('project_files', function (Blueprint $table) {
                $table->unsignedBigInteger('version_group_id')->nullable();
                $table->unsignedInteger('version_number')->default(1);
            });
        }

        DB::table('project_files')
            ->whereNull('version_group_id')
            ->update(['version_group_id' => DB::raw('id')]);

        $indexes = DB::connection()->getDriverName() === 'mysql'
            ? collect(DB::select(
                "SELECT INDEX_NAME AS name FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_files'"
            ))->pluck('name')->all()
            : [];
        if (! in_array('pf_group_version_idx', $indexes, true)) {
            try {
                Schema::table('project_files', function (Blueprint $table) {
                    $table->index(['version_group_id', 'version_number'], 'pf_group_version_idx');
                });
            } catch (Throwable) {
                // Index already exists (resumed partial run).
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_files', 'version_group_id')) {
            Schema::table('project_files', function (Blueprint $table) {
                $table->dropIndex('pf_group_version_idx');
                $table->dropColumn(['version_group_id', 'version_number']);
            });
        }
    }
};
