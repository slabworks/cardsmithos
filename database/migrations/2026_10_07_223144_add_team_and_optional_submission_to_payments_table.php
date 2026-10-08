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
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('team_id')->nullable()->after('id');
            $table->string('note')->nullable()->after('reference');
        });

        DB::statement('UPDATE payments SET team_id = (SELECT submissions.team_id FROM submissions WHERE submissions.id = payments.submission_id) WHERE payments.submission_id IS NOT NULL');

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('team_id')->nullable(false)->change();
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();

            $table->dropForeign(['submission_id']);
            $table->unsignedBigInteger('submission_id')->nullable()->change();
            $table->foreign('submission_id')->references('id')->on('submissions')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('payments')->whereNull('submission_id')->delete();

        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['submission_id']);
            $table->unsignedBigInteger('submission_id')->nullable(false)->change();
            $table->foreign('submission_id')->references('id')->on('submissions')->cascadeOnDelete();

            $table->dropConstrainedForeignId('team_id');
            $table->dropColumn('note');
        });
    }
};
