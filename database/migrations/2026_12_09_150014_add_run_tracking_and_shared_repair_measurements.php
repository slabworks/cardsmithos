<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_treatments', function (Blueprint $table) {
            $table->uuid('run_id')->nullable();
        });
        Schema::table('repair_attempts', function (Blueprint $table) {
            $table->foreignId('source_card_id')->nullable()->unique()->constrained('cards')->nullOnDelete();
            $table->json('shared_runs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('repair_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_card_id');
            $table->dropColumn('shared_runs');
        });
        Schema::table('card_treatments', function (Blueprint $table) {
            $table->dropColumn('run_id');
        });
    }
};
