<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            // Payment QR image (BE-017, docs/WORKSPACE_SETTINGS_CONTRACT.md
            // D5): path of the agency's single bank-transfer QR image on
            // the private disk. NULL while the agency has not uploaded
            // one (the QR is optional). The path is storage-internal and
            // is never serialized by any API resource.
            $table->string('payment_qr_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn('payment_qr_path');
        });
    }
};
