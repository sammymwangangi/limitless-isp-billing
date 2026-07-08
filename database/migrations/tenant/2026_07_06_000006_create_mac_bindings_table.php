<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAC bindings for hotspot auto-authentication: a known device MAC is allowed
 * onto the network without a login page. Backed by a RADIUS user keyed on the
 * MAC (the NAS sends the MAC as the username for MAC-auth).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mac_bindings', function (Blueprint $table) {
            $table->id();
            $table->string('mac_address')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description')->nullable();
            $table->string('status')->default('active'); // active | blocked
            $table->timestamp('last_seen')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mac_bindings');
    }
};
