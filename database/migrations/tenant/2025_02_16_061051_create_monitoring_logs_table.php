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
        Schema::create('monitoring_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('rx_rate')->default(0); // Download rate in bits/second
            $table->bigInteger('tx_rate')->default(0); // Upload rate in bits/second
            $table->integer('signal_strength')->nullable(); // Signal strength in dBm
            $table->integer('ccq')->nullable(); // Client Connection Quality (0-100)
            $table->integer('noise_floor')->nullable(); // Noise floor in dBm
            $table->string('tx_rate_limit')->nullable(); // Transmit rate limit
            $table->string('rx_rate_limit')->nullable(); // Receive rate limit
            $table->json('interface_details')->nullable(); // Additional interface details
            $table->timestamps();
            
            $table->index(['device_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitoring_logs');
    }
};
