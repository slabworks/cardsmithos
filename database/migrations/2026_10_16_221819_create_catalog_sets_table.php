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
        Schema::create('catalog_sets', function (Blueprint $table) {
            $table->id();
            $table->string('game');
            $table->string('external_id');
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('series')->nullable();
            $table->string('language_code', 2);
            $table->date('released_on')->nullable();
            $table->unsignedInteger('remote_total')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['game', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalog_sets');
    }
};
