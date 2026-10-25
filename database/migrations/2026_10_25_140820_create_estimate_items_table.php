<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_card_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('position');
            $table->string('name');
            $table->string('tcg');
            $table->string('collector_number')->nullable();
            $table->string('set_name')->nullable();
            $table->unsignedBigInteger('fee_cents');
            $table->string('decision')->nullable();
            $table->timestamps();

            $table->index(['estimate_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimate_items');
    }
};
