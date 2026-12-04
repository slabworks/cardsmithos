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
        Schema::table('repair_attempt_comments', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('repair_attempt_comments')->cascadeOnDelete();
            $table->unsignedBigInteger('thread_id')->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('repair_attempt_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropIndex(['thread_id']);
            $table->dropColumn('thread_id');
        });
    }
};
