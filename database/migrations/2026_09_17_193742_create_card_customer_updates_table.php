<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('card_customer_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending')->index();
            $table->longText('steps_taken')->nullable();
            $table->longText('discussion')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('cards')->orderBy('id')->each(function (object $card) use ($now): void {
            DB::table('card_customer_updates')->insert([
                'card_id' => $card->id,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('card_customer_updates');
    }
};
