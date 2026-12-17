<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Account deletion: deactivated at once, purged after 30 days.
            $table->timestamp('deactivated_at')->nullable()->index();
            // Notification preferences.
            $table->string('digest_frequency', 10)->default('daily');
            $table->time('quiet_start')->nullable();
            $table->time('quiet_end')->nullable();
            $table->boolean('quiet_bypass_critical')->default(true);
            $table->timestamp('last_digest_at')->nullable();
            $table->timestamp('last_monthly_summary_at')->nullable();
        });

        Schema::table('findings', function (Blueprint $table) {
            // Null = the user has not been alerted about this finding yet.
            $table->timestamp('alerted_at')->nullable();
            $table->index(['user_id', 'alerted_at']);
        });

        // Personal security log, shown to the user, kept one year.
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('ip', 45)->nullable();
            $table->string('device')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->index();

            $table->index(['user_id', 'created_at']);
        });

        // Devices that already signed in, identified by a random id kept in an encrypted cookie.
        Schema::create('known_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_hash', 64);
            $table->string('label');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['user_id', 'device_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('known_devices');
        Schema::dropIfExists('security_events');
        Schema::table('findings', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'alerted_at']);
            $table->dropColumn('alerted_at');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['deactivated_at', 'digest_frequency', 'quiet_start', 'quiet_end', 'quiet_bypass_critical', 'last_digest_at', 'last_monthly_summary_at']);
        });
    }
};
