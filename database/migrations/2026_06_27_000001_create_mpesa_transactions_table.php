<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central-database registry that maps an M-Pesa CheckoutRequestID to the tenant
 * that initiated it. M-Pesa STK callbacks arrive with no tenant context and no
 * Paybill shortcode in the payload, so this table is how an incoming callback is
 * attributed to exactly one tenant before tenancy is initialized.
 *
 * Lives on the CENTRAL connection only.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('tenancy.database.central_connection');
    }

    public function up(): void
    {
        Schema::create('mpesa_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('checkout_request_id')->unique();
            $table->string('merchant_request_id')->nullable();
            $table->string('tenant_id')->index();
            $table->string('shortcode')->index();
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('phone')->nullable();
            $table->string('status')->default('pending'); // pending, completed, failed
            $table->integer('result_code')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_transactions');
    }
};
