<?php

use App\Models\Customer;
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
        // Ciphertext is longer than the original string columns, so widen them before encrypting.
        Schema::table('customers', function (Blueprint $table) {
            $table->text('phone')->nullable()->change();
            $table->text('address_line')->nullable()->change();
            $table->text('address_city')->nullable()->change();
            $table->text('address_region')->nullable()->change();
            $table->text('address_postal_code')->nullable()->change();
            $table->text('address_country')->nullable()->change();
        });

        Customer::encryptPlaintextContactDetails();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Customer::decryptStoredContactDetails();

        Schema::table('customers', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->change();
            $table->string('address_line')->nullable()->change();
            $table->string('address_city', 100)->nullable()->change();
            $table->string('address_region', 100)->nullable()->change();
            $table->string('address_postal_code', 20)->nullable()->change();
            $table->string('address_country', 2)->nullable()->change();
        });
    }
};
