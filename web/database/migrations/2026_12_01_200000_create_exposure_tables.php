<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->default('fr');
            $table->string('timezone', 64)->default('Europe/Paris');
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->boolean('marketing_opt_in')->default(false);
        });

        // Anything the platform watches. The raw value is encrypted; value_hash (HMAC) is used for lookups.
        Schema::create('assets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('value');
            $table->string('value_hash', 64);
            $table->string('display_value');
            $table->string('status', 20)->default('pending');
            $table->timestamp('verification_sent_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('reverify_at')->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'type', 'value_hash']);
            $table->index(['status', 'last_scanned_at']);
        });

        Schema::create('scans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('asset_id')->constrained()->cascadeOnDelete();
            $table->string('trigger', 20);
            $table->string('status', 20)->default('queued');
            $table->json('stats')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'created_at']);
        });

        Schema::create('findings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('asset_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30);
            $table->string('type', 50);
            $table->string('fingerprint', 64);
            $table->string('title');
            $table->text('summary');
            $table->string('severity', 10);
            $table->text('evidence')->nullable();
            $table->json('data_types')->nullable();
            $table->string('source', 50);
            $table->boolean('is_simulated')->default(false);
            $table->date('occurred_on')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->string('status', 20)->default('new');
            $table->text('status_reason')->nullable();
            $table->date('accepted_until')->nullable();
            $table->json('completed_steps')->nullable();
            $table->boolean('came_back')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['asset_id', 'fingerprint']);
            $table->index(['user_id', 'status', 'severity']);
        });

        Schema::create('score_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->char('grade', 1);
            $table->json('counts');
            $table->json('subscores');
            $table->timestamp('created_at');

            $table->index(['user_id', 'created_at']);
        });

        // Free scans from the landing page. The email is never stored in clear text.
        Schema::create('free_scans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('email_hash', 64)->index();
            $table->string('ip_hash', 64);
            $table->string('status', 20)->default('queued');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('free_scans');
        Schema::dropIfExists('score_snapshots');
        Schema::dropIfExists('findings');
        Schema::dropIfExists('scans');
        Schema::dropIfExists('assets');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['locale', 'timezone', 'terms_version', 'terms_accepted_at', 'marketing_opt_in']);
        });
    }
};
