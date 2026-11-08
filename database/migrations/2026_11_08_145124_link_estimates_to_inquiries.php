<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estimates', function (Blueprint $table) {
            $table->unsignedBigInteger('service_waiver_id')->nullable()->change();
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('estimate_items', function (Blueprint $table) {
            $table->json('inquiry_details')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('estimates')->whereNull('service_waiver_id')->exists()) {
            throw new RuntimeException('Link inquiry estimates to waivers before rolling back this migration.');
        }
        Schema::table('estimate_items', function (Blueprint $table) {
            $table->dropColumn('inquiry_details');
        });
        Schema::table('estimates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inquiry_id');
            $table->unsignedBigInteger('service_waiver_id')->nullable(false)->change();
        });
    }
};
