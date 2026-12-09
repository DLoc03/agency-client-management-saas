<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            // Agency branding for the white-label Client Portal
            // (BE-021, FE-038 Part 4 item 1, DEC-039): the logo image
            // path on the private disk — storage-internal like
            // payment_qr_path, never serialized — and the brand colour
            // as a #RRGGBB hex string. Both NULL while the agency has
            // not set up its branding (the Portal then falls back to
            // the default brand).
            $table->string('logo_path')->nullable();
            $table->char('brand_color', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'brand_color']);
        });
    }
};
