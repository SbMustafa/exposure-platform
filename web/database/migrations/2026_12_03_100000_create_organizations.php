<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('siren', 9)->nullable();
            $table->string('billing_email')->nullable();
            $table->boolean('monthly_report')->default(true);
            $table->string('digest_frequency', 10)->default('daily');
            $table->timestamp('last_digest_at')->nullable();
            $table->timestamp('last_report_at')->nullable();
            $table->timestamps();
        });

        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();

            $table->unique(['organization_id', 'user_id']);
        });

        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 20);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        // Everything the platform watches now belongs either to a person (user_id) or to an organization
        // (organization_id), never both: personal and company data never mix.
        foreach (['assets', 'findings', 'scans', 'score_snapshots'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->change();
                $table->foreignId('organization_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
                $table->index('organization_id');
            });
        }

        Schema::table('assets', function (Blueprint $table) {
            // Employee work addresses monitored by the company (no per-employee confirmation: the company owns the domain).
            $table->boolean('is_employee')->default(false);
            $table->string('label')->nullable();
            // Offboarded employees: monitoring stops at once, findings are purged after 30 days.
            $table->timestamp('offboarded_at')->nullable();
            $table->unique(['organization_id', 'type', 'value_hash']);
        });

        Schema::table('findings', function (Blueprint $table) {
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
        });

        Schema::create('finding_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('finding_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at');
        });

        // Organization audit trail: who did what, when, from where. Kept one year.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('target')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at');

            $table->index(['organization_id', 'created_at']);
        });

        // Billing state, for both people (Personal / Family) and organizations (Business).
        foreach (['users', 'organizations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('plan', 20)->nullable();
                $table->string('stripe_customer_id')->nullable()->index();
                $table->string('stripe_subscription_id')->nullable();
                $table->string('subscription_status', 20)->nullable();
                $table->timestamp('trial_ends_at')->nullable();
                $table->timestamp('current_period_end')->nullable();
                $table->boolean('cancel_at_period_end')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'organizations'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->dropColumn(['plan', 'stripe_customer_id', 'stripe_subscription_id', 'subscription_status', 'trial_ends_at', 'current_period_end', 'cancel_at_period_end']));
        }
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('finding_comments');
        Schema::table('findings', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assignee_id');
            $t->dropColumn('due_on');
        });
        Schema::table('assets', fn (Blueprint $t) => $t->dropColumn(['is_employee', 'label', 'offboarded_at']));
        foreach (['assets', 'findings', 'scans', 'score_snapshots'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->dropConstrainedForeignId('organization_id'));
        }
        Schema::dropIfExists('organization_invitations');
        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('organizations');
    }
};
