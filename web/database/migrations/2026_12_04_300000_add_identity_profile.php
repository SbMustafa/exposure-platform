<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Identity profile (first name, last name, birth year, city), encrypted. Used to give context
            // to the exposure view and to confirm matches. Never used as a breach search key on its own.
            $table->text('identity_profile')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('identity_profile'));
    }
};
