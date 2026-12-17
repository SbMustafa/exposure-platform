<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A delisting request concerns one specific URL (the search result to drop). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('removal_requests', function (Blueprint $table) {
            $table->text('target_url')->nullable()->after('target_name');
        });
    }

    public function down(): void
    {
        Schema::table('removal_requests', function (Blueprint $table) {
            $table->dropColumn('target_url');
        });
    }
};
