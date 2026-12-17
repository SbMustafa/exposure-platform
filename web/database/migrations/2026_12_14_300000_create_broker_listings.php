<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 — broker scanner. A candidate listing found (or to check) for one user on one searchable
 * broker. The user confirms "this is me" or "not me"; a confirmed listing feeds the removal engine.
 * Identity-based, so it is not a Finding (findings require an asset).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broker_listings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('data_broker_id')->constrained()->cascadeOnDelete();
            $table->string('confidence', 10)->default('unknown'); // high | medium | low | unknown
            $table->boolean('matched')->default(false);           // the scan saw the name on the page
            $table->string('result_url')->nullable();             // the filled search URL to verify
            $table->string('status', 15)->default('candidate');   // candidate | confirmed | dismissed
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'data_broker_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broker_listings');
    }
};
