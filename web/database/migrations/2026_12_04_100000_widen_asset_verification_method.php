<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "attestation" (11 chars) did not fit in 10.
        Schema::table('assets', fn (Blueprint $table) => $table->string('verification_method', 20)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->string('verification_method', 10)->nullable()->change());
    }
};
