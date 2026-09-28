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
        Schema::table('todos', function (Blueprint $table) {
            $table->date('due_on')->nullable()->after('body');
            $table->date('remind_on')->nullable()->after('due_on')->index();
            $table->unsignedSmallInteger('remind_days_before')->nullable()->after('remind_on');
            $table->timestamp('reminder_sent_at')->nullable()->after('remind_days_before');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->dropIndex(['remind_on']);
            $table->dropColumn(['due_on', 'remind_on', 'remind_days_before', 'reminder_sent_at']);
        });
    }
};
