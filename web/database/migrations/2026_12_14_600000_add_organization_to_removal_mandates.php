<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An organization can also mandate the platform. The mandate then carries organization_id (the owner)
 * and user_id (the member who signed, for audit). A personal mandate has organization_id NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('removal_mandates', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
            $table->index('organization_id');
        });
    }

    public function down(): void
    {
        Schema::table('removal_mandates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });
    }
};
