<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // DEC-043 (BE-038): task collaborators — the accountable
        // assignee stays `tasks.assignee_id`; collaborators only
        // follow the task (notifications, comments, time entries).
        // Tenant-scoped like every domain table; short explicit
        // index names stay under MySQL's 64-character limit, and
        // the hasTable guard makes the migration resumable.
        if (! Schema::hasTable('task_collaborators')) {
            Schema::create('task_collaborators', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agency_id')->constrained('agencies')->cascadeOnDelete();
                $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['task_id', 'user_id'], 'tc_task_user_uq');
                $table->index(['agency_id', 'user_id'], 'tc_agency_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('task_collaborators');
    }
};
