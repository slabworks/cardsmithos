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
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->string('direction')->default('outbound')->index();
            $table->decimal('amount', 10, 2)->default(0);
            $table->date('shipped_at')->nullable()->index();
            $table->string('carrier', 60)->nullable();
            $table->string('reference')->nullable();
            $table->string('tracking_number')->nullable()->index();
            $table->string('address_line')->nullable();
            $table->string('address_city', 100)->nullable();
            $table->string('address_region', 100)->nullable();
            $table->string('address_postal_code', 20)->nullable();
            $table->string('address_country', 2)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
