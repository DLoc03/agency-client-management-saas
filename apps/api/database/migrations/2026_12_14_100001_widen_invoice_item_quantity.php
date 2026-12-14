<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-031 (DEC-041 RC-4): time-to-billing lines carry quantity as
 * exact hours (minutes / 60, PO ruling — no rounding to increments),
 * so 100 minutes is 1.6667 hours. The original decimal(10,2) would
 * silently truncate that to 1.67 and make quantity x unit_price
 * disagree with the stored amount. Widen to decimal(12,4); existing
 * two-decimal quantities keep their exact value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('quantity', 12, 4)->change();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('quantity', 10, 2)->change();
        });
    }
};
