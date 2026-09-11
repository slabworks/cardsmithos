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
        Schema::create('cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->string('name')->index();
            $table->string('tcg')->default('other')->index();
            $table->longText('work_done')->nullable();
            $table->string('status')->default('pending')->index();
            $table->string('condition_before')->nullable();
            $table->string('condition_after')->nullable();
            $table->unsignedInteger('restoration_time')->nullable();
            $table->string('rate_type')->default('flat');
            $table->decimal('estimated_fee', 10, 2)->nullable();
            $table->boolean('fee_is_manual')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cards');
    }
};
