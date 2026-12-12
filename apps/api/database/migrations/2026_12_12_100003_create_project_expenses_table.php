<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RC-3 project expenses (BE-030, DEC-041): two kinds hang off a
 * project — pass_through (paid on the client's behalf, billed back
 * as its own invoice line in RC-4) and internal (project cost only,
 * feeds profitability). Amounts keep the original amount + currency
 * plus a hand-entered converted amount in the agency base currency
 * (PO provisional ruling); invoices always use the base currency.
 * markup_percent is the optional pass-through management fee.
 * Receipts live on the private disk; the stored path is never
 * serialized. invoice_item_id is the billed marker RC-4 sets
 * (nullOnDelete so deleting a draft invoice releases the expense).
 * Agency-level operating costs are out of scope (DEC-041).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('category', 30);
            $table->string('description', 500);
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3);
            $table->decimal('converted_amount', 14, 2);
            $table->decimal('markup_percent', 5, 2)->default(0);
            $table->date('spent_on');
            $table->string('receipt_path')->nullable();
            $table->string('receipt_original_name')->nullable();
            $table->string('receipt_mime_type')->nullable();
            $table->unsignedBigInteger('receipt_size_bytes')->nullable();
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['agency_id', 'project_id', 'kind']);
            $table->index(['agency_id', 'project_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_expenses');
    }
};
