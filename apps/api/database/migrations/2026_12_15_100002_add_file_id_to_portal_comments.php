<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AP-3 (DEC-042, BE-035): a Portal comment may pin to one
        // concrete file version; null keeps the project thread.
        if (! Schema::hasColumn('portal_comments', 'file_id')) {
            Schema::table('portal_comments', function (Blueprint $table) {
                $table->foreignId('file_id')->nullable()->after('project_id')
                    ->constrained('project_files')->nullOnDelete();
                $table->index(['file_id', 'created_at'], 'pc_file_created_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('portal_comments', 'file_id')) {
            Schema::table('portal_comments', function (Blueprint $table) {
                $table->dropForeign(['file_id']);
                $table->dropIndex('pc_file_created_idx');
                $table->dropColumn('file_id');
            });
        }
    }
};
