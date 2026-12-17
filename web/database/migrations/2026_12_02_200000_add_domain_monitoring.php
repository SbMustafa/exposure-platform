<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            // dns | file | email (email assets: email)
            $table->string('verification_method', 10)->nullable();
            $table->text('verification_token')->nullable();
            $table->timestamp('last_verification_check_at')->nullable();
            $table->timestamp('last_light_scan_at')->nullable();
        });

        // What a domain scan saw (subdomains, IPs, ports, technologies, certificate...), used for the
        // inventory view and to detect what is new between two scans.
        Schema::create('domain_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->json('data');
            $table->timestamp('created_at');

            $table->index(['asset_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_snapshots');
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn(['verification_method', 'verification_token', 'last_verification_check_at', 'last_light_scan_at']);
        });
    }
};
