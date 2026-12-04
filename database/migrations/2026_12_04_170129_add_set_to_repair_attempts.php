<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_attempts', function (Blueprint $table) {
            $table->foreignId('catalog_set_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_card_id')->nullable()->change();
        });

        DB::table('repair_attempts')->update(['catalog_set_id' => DB::raw('(select catalog_set_id from catalog_cards where catalog_cards.id = repair_attempts.catalog_card_id)')]);

        Schema::table('repair_attempts', function (Blueprint $table) {
            $table->foreignId('catalog_set_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('repair_attempts')->whereNull('catalog_card_id')->exists()) {
            throw new RuntimeException('Assign cards to set-wide entries before rolling back.');
        }
        Schema::table('repair_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('catalog_set_id');
            $table->foreignId('catalog_card_id')->nullable(false)->change();
        });
    }
};
