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
        Schema::table('service_waivers', function (Blueprint $table) {
            $table->string('package_code', 8)->nullable()->unique()->after('agreement_text');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_waivers', function (Blueprint $table) {
            $table->dropUnique(['package_code']);
            $table->dropColumn('package_code');
        });
    }
};
