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
        Schema::table('catalog_sets', function (Blueprint $table) {
            $table->text('logo_url')->nullable();
            $table->text('symbol_url')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalog_sets', function (Blueprint $table) {
            $table->dropColumn(['logo_url', 'symbol_url']);
        });
    }
};
