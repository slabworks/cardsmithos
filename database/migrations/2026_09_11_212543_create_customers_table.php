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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->index();
            $table->string('email')->nullable()->index();
            $table->string('phone', 30)->nullable();
            $table->string('platform')->nullable()->index();
            $table->string('handle')->nullable();
            $table->string('referral_source')->nullable()->index();
            $table->string('address_line')->nullable();
            $table->string('address_city', 100)->nullable();
            $table->string('address_region', 100)->nullable();
            $table->string('address_postal_code', 20)->nullable();
            $table->string('address_country', 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
