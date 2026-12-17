<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 — GDPR removal engine (foundations): the staff-maintained broker catalog, the
 * per-user mandate that authorizes the platform to act, the removal requests themselves, and
 * a per-request event timeline (the evidence trail for a later CNIL complaint).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Catalog of data brokers / services, maintained by platform staff. Global, not per user.
        Schema::create('data_brokers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('country', 2)->nullable();
            $table->string('category', 20);                 // people_search | marketing_list | b2b_contacts | risk_scoring
            $table->boolean('searchable')->default(false);
            $table->string('search_url_pattern')->nullable();
            $table->string('removal_method', 10);           // web_form | email | postal
            $table->string('dpo_email')->nullable();
            $table->string('removal_url')->nullable();
            $table->text('postal_address')->nullable();
            $table->json('info_required')->nullable();       // ['name','email',...]
            $table->unsignedSmallInteger('median_response_days')->nullable();
            $table->unsignedTinyInteger('relisting_rate')->nullable(); // percent of people who reappear
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['name', 'country']);
        });

        // The electronic mandate a user signs before the first request. Revocable at any time.
        Schema::create('removal_mandates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('version', 20);
            $table->text('scope');                           // what may be sent and to whom
            $table->timestamp('signed_at');
            $table->string('signature_ip', 45)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });

        // One removal request per (target, type). Follows the GDPR lifecycle until the data is gone.
        Schema::create('removal_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // Personal and company data never mix: exactly one of these is set (like findings).
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('finding_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('data_broker_id')->nullable()->constrained()->nullOnDelete();
            $table->string('target_name');                   // denormalized: broker or service name
            $table->string('type', 20);                      // access | erasure | objection | consent_withdrawal | delisting
            $table->string('method', 10);                    // web_form | email | postal
            $table->string('legal_basis', 30);               // gdpr_art_17, gdpr_art_15, ...
            $table->string('status', 20)->default('draft');  // draft | sent | acknowledged | completed | refused | no_answer | needs_info
            $table->text('status_reason')->nullable();
            $table->string('reply_classification', 20)->nullable(); // deleted | needs_info | refused | no_data | unclear
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('refused_at')->nullable();
            $table->timestamp('deadline_at')->nullable();     // legal deadline (1 month, extendable to 3)
            $table->string('next_action', 40)->nullable();
            $table->timestamp('next_action_at')->nullable();
            $table->string('letter_path')->nullable();
            $table->boolean('confirmed_by_rescan')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['organization_id', 'status']);
            $table->index('next_action_at');
        });

        // Timeline / audit for each request (created, sent, reminder, acknowledged, completed, ...).
        Schema::create('removal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('removal_request_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->text('note')->nullable();
            $table->timestamp('created_at');

            $table->index('removal_request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('removal_events');
        Schema::dropIfExists('removal_requests');
        Schema::dropIfExists('removal_mandates');
        Schema::dropIfExists('data_brokers');
    }
};
