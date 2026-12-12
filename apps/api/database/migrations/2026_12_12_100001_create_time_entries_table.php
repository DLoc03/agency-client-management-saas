<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RC-1 time foundation (BE-028, DEC-041): manual time entries plus
 * task estimates. The PO ruled manual entry first — there is no
 * timer in this slice, so started_at/ended_at are always both set
 * and source is always `manual` (the column exists so a later timer
 * slice can tell its rows apart).
 *
 * Rate snapshot columns land now (nullable, unused) so RC-2 can
 * start filling them without another schema change to this table;
 * invoice_item_id is the billed marker RC-4 will set (nullOnDelete
 * so deleting a draft invoice releases its entries). Edit trace
 * columns keep who edited, when, and the original interval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('estimated_minutes')->nullable();
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at');
            $table->unsignedInteger('duration_minutes');
            $table->boolean('billable')->default(true);
            $table->string('note', 1000)->nullable();
            $table->string('source', 20)->default('manual');
            // RC-2 fills these; nullable until rates exist.
            $table->decimal('cost_rate_snapshot', 14, 2)->nullable();
            $table->decimal('billable_rate_snapshot', 14, 2)->nullable();
            // RC-4 billed marker.
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
            // Manual-edit trace (DEC-041): editor, time, originals.
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('edited_at')->nullable();
            $table->dateTime('original_started_at')->nullable();
            $table->dateTime('original_ended_at')->nullable();
            $table->unsignedInteger('original_duration_minutes')->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'membership_id', 'started_at']);
            $table->index(['agency_id', 'project_id', 'started_at']);
            $table->index(['agency_id', 'task_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('estimated_minutes');
        });
    }
};
