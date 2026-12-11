<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform Console audit log (BE-025, SA-5, DEC-040): every
 * state-changing action inside the platform realm leaves one row
 * here, written through the single PlatformAudit support class.
 * This partly reverses DEC-033 (which had excluded a dedicated
 * audit table from the minimal console) so the destructive slices
 * SA-3/SA-4 land with a trace from day one.
 *
 * The actor columns are a snapshot (id + name + email + role at
 * action time) with NO foreign key (DEC-040 E7): the audit row
 * must survive the platform account being deactivated or deleted,
 * and the same holds for the target — target_type/target_id are
 * plain references, target_label keeps a human-readable snapshot
 * (agency slug/name) for when the target itself is gone.
 *
 * Rows are append-only: no updated_at, and no API updates or
 * deletes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_audit_logs', function (Blueprint $table) {
            $table->id();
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

            $table->index(['target_type', 'target_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
    }
};
