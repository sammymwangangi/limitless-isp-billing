<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prepaid hotspot vouchers (scratch-card style). A voucher is generated in a
 * batch, sold, then redeemed at the captive portal — redemption provisions a
 * time/bandwidth-limited RADIUS user keyed on the voucher code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('batch')->nullable()->index();
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('validity_days')->default(1);
            $table->bigInteger('data_cap_mb')->nullable();
            $table->string('status')->default('unused'); // unused | used | expired | disabled
            $table->string('used_by')->nullable();        // MAC or phone that redeemed it
            $table->timestamp('used_at')->nullable();
            $table->timestamp('expires_at')->nullable();   // unused-voucher expiry
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
    }
};
