<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_waiver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token', 40)->unique();
            $table->string('status')->default('draft');
            $table->string('currency', 3);
            $table->unsignedInteger('tax_basis_points');
            $table->string('customer_name');
            $table->string('customer_email');
            $table->text('terms');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->string('signer_name')->nullable();
            $table->string('signer_ip', 45)->nullable();
            $table->text('signer_user_agent')->nullable();
            $table->text('customer_note')->nullable();
            $table->unsignedBigInteger('approved_subtotal_cents')->nullable();
            $table->unsignedBigInteger('approved_tax_cents')->nullable();
            $table->unsignedBigInteger('approved_total_cents')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimates');
    }
};
