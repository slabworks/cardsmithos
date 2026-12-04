<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_attempt_votes', function (Blueprint $table) {
            $table->foreignId('repair_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reaction', 7);
            $table->primary(['repair_attempt_id', 'user_id']);
        });

        Schema::create('repair_attempt_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_attempt_comments');
        Schema::dropIfExists('repair_attempt_votes');
    }
};
