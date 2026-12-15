<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AP-2 approval due dates + reminders (DEC-042): an optional
     * due_date per approval request, plus one stamp per reminder
     * milestone (due-soon, overdue) so each milestone emails the
     * client at most once per due date. Overdue itself is derived
     * at read time, never stored. Index names explicit and short
     * (MySQL 64-char limit); every step guards so a partially
     * applied run can simply be re-run.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('approval_requests', 'due_date')) {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->date('due_date')->nullable();
                $table->timestamp('reminder_due_sent_at')->nullable();
                $table->timestamp('reminder_overdue_sent_at')->nullable();
            });
        }

        $indexes = DB::connection()->getDriverName() === 'mysql'
            ? collect(DB::select(
                "SELECT INDEX_NAME AS name FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'approval_requests'"
            ))->pluck('name')->all()
            : [];
        if (! in_array('ar_status_due_idx', $indexes, true)) {
            try {
                Schema::table('approval_requests', function (Blueprint $table) {
                    $table->index(['status', 'due_date'], 'ar_status_due_idx');
                });
            } catch (Throwable) {
                // Index already exists (resumed partial run).
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('approval_requests', 'due_date')) {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->dropIndex('ar_status_due_idx');
                $table->dropColumn(['due_date', 'reminder_due_sent_at', 'reminder_overdue_sent_at']);
            });
        }
    }
};
