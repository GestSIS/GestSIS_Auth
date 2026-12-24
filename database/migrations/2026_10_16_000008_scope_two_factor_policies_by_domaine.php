<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('two_factor_policies', function (Blueprint $table) {
            $table->foreignId('domaine_id')->nullable()->after('id')->constrained();
        });

        Schema::table('two_factor_policies', function (Blueprint $table) {
            $table->unique('domaine_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('two_factor_policies', function (Blueprint $table) {
            $table->dropUnique(['domaine_id']);
            $table->dropConstrainedForeignId('domaine_id');
        });
    }
};
