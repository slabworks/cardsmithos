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
        Schema::table('estimates', function (Blueprint $table): void {
            $table->string('customer_email')->nullable()->change();
            $table->dropForeign(['service_waiver_id']);
            $table->foreign('service_waiver_id')->references('id')->on('service_waivers')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('estimates')->whereNull('customer_email')->exists()) {
            throw new RuntimeException('Add an email to link-only estimates before rolling back this migration.');
        }

        Schema::table('estimates', function (Blueprint $table): void {
            $table->string('customer_email')->nullable(false)->change();
            $table->dropForeign(['service_waiver_id']);
            $table->foreign('service_waiver_id')->references('id')->on('service_waivers')->cascadeOnDelete();
        });
    }
};
