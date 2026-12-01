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
        Schema::table('submissions', function (Blueprint $table): void {
            $table->foreignId('estimate_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        Schema::table('cards', function (Blueprint $table): void {
            $table->foreignId('estimate_item_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table): void {
            $table->dropForeign(['estimate_item_id']);
            $table->dropUnique(['estimate_item_id']);
            $table->dropColumn('estimate_item_id');
        });

        Schema::table('submissions', function (Blueprint $table): void {
            $table->dropForeign(['estimate_id']);
            $table->dropUnique(['estimate_id']);
            $table->dropColumn('estimate_id');
        });
    }
};
