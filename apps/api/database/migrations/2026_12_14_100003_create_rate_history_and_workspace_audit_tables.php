<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RC-5a backfill foundation (BE-032, PO-approved plan 2026-12-14):
 * effective-dated member rate history + Workspace audit log.
 *
 * memberships.cost_rate/billable_rate stay the CURRENT rates (every
 * RC-2 -> RC-4 reader is untouched); membership_rate_history records
 * each rate period so Historical Effective Rate backfill can price
 * an entry by the rate in force on its work date. Existing rates are
 * seeded as one open period effective from the day this migration
 * runs (PO ruling) — honest about the data: past rate changes were
 * overwritten and cannot be reconstructed, so entries older than the
 * seed are priced through Current Rate with a warning instead.
 *
 * workspace_audit_logs mirrors the Platform Console audit design
 * (SA-5): tenant-scoped, actor snapshotted with no foreign key,
 * append-only, written through one support class inside the same
 * transaction as the action it traces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_rate_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->decimal('cost_rate', 14, 2)->nullable();
            $table->decimal('billable_rate', 14, 2)->nullable();
            $table->date('effective_from');
            // Null = currently in force.
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['agency_id', 'membership_id', 'effective_from']);
        });

        Schema::create('workspace_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_email')->nullable();
            $table->string('actor_role')->nullable();
            $table->string('action')->index();
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('target_label')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['agency_id', 'action']);
            $table->index(['target_type', 'target_id']);
            $table->index('created_at');
        });

        // Seed one open history period per membership that already
        // carries a rate, effective from today (migration run date).
        // Raw table access is safe here: a migration runs outside any
        // tenant context and must seed every agency's memberships,
        // copying each row's own agency_id into its history row.
        $today = now()->toDateString();
        $now = now();

        DB::table('memberships')
            ->where(fn ($q) => $q->whereNotNull('cost_rate')->orWhereNotNull('billable_rate'))
            ->orderBy('id')
            ->chunkById(500, function ($memberships) use ($today, $now) {
                DB::table('membership_rate_history')->insert(
                    $memberships->map(fn ($m) => [
                        'agency_id' => $m->agency_id,
                        'membership_id' => $m->id,
                        'cost_rate' => $m->cost_rate,
                        'billable_rate' => $m->billable_rate,
                        'effective_from' => $today,
                        'effective_to' => null,
                        'created_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all()
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_audit_logs');
        Schema::dropIfExists('membership_rate_history');
    }
};
