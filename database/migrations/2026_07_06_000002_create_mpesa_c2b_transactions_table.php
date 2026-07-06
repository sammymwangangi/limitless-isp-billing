<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central ledger of every C2B (paybill) payment Safaricom confirms to us.
 * Written for ALL confirmations — even ones we cannot attribute to a tenant or
 * customer — so no payment is ever silently lost. Settlement into a tenant's own
 * Payment record happens separately when a customer match is found.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mpesa_c2b_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('trans_id')->unique();          // M-Pesa receipt (idempotency key)
            $table->string('tenant_id')->nullable()->index();
            $table->string('shortcode')->nullable();
            $table->string('bill_ref')->nullable();         // account number the payer typed
            $table->string('msisdn')->nullable();           // payer phone
            $table->decimal('amount', 10, 2)->default(0);
            $table->boolean('matched')->default(false);     // settled into a tenant Payment?
            $table->unsignedBigInteger('payment_id')->nullable(); // tenant-side Payment id
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_c2b_transactions');
    }
};
