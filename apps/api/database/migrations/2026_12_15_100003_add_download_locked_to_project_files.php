<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AP-4 (DEC-042, BE-036): staff may arm a payment download
        // lock on a deliverable file. Default off, so existing
        // files are never locked retroactively; the effective lock
        // is derived at read time from the project's invoices.
        if (! Schema::hasColumn('project_files', 'download_locked')) {
            Schema::table('project_files', function (Blueprint $table) {
                $table->boolean('download_locked')->default(false)->after('client_visible');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_files', 'download_locked')) {
            Schema::table('project_files', function (Blueprint $table) {
                $table->dropColumn('download_locked');
            });
        }
    }
};
