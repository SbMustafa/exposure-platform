<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** White-label branding for the client-facing PDF reports: the MSP's logo and accent colour. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('brand_logo_path')->nullable()->after('plan');
            $table->string('brand_color', 7)->nullable()->after('brand_logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['brand_logo_path', 'brand_color']);
        });
    }
};
