<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RC-2 member rates + weekly capacity (BE-029, DEC-041).
 *
 * cost_rate / billable_rate are hourly rates in the agency base
 * currency, nullable until the Owner sets them; time entries
 * snapshot them at record time so history never moves when a rate
 * changes. Cost rate is Owner-only this round (PO ruling) — the
 * columns exist on every membership but are only ever serialized
 * behind the time.rates.* permissions, which no non-Owner role
 * holds. weekly_capacity_minutes defaults to a 40-hour week.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->decimal('cost_rate', 14, 2)->nullable();
            $table->decimal('billable_rate', 14, 2)->nullable();
            $table->unsignedInteger('weekly_capacity_minutes')->default(2400);
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn(['cost_rate', 'billable_rate', 'weekly_capacity_minutes']);
        });
    }
};
