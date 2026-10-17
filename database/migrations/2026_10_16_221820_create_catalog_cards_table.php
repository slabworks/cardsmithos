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
        Schema::create('catalog_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_set_id')->constrained()->cascadeOnDelete();
            $table->string('game');
            $table->string('external_id');
            $table->string('name');
            $table->string('number')->nullable();
            $table->string('printed_number')->nullable();
            $table->string('rarity')->nullable();
            $table->string('language_code', 2);
            $table->string('image_path')->nullable();
            $table->timestamps();

            $table->unique(['game', 'external_id']);
            $table->index(['game', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalog_cards');
    }
};
