<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Platform staff role: super_admin | support. Null for every customer.
            $table->string('staff_role', 20)->nullable()->index();
            // Suspended by staff (abuse): cannot sign in.
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason')->nullable();
        });

        // Staff see a customer's details only with the customer's approval, for 24 hours.
        Schema::create('support_access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('denied_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // Every staff action. Never updated or deleted by the application.
        Schema::create('staff_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->string('target')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();
        });

        // Instant switches (a module or provider can be turned off without a deploy).
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('value');
            $table->timestamp('updated_at')->nullable();
        });

        // Domains whose owners asked not to be scanned (abuse handling).
        Schema::create('blocked_domains', function (Blueprint $table) {
            $table->string('domain')->primary();
            $table->string('reason');
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_domains');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('staff_audit_logs');
        Schema::dropIfExists('support_access_grants');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['staff_role', 'suspended_at', 'suspension_reason']));
    }
};
