<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Create routers table
        Schema::create('routers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('ip_address');
            $table->string('nas_identifier')->unique();
            $table->string('type')->default('pppoe');
            $table->integer('api_port')->default(8728);
            $table->string('api_username');
            $table->string('api_password');
            $table->text('description')->nullable();
            $table->string('location')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        // Create devices table
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('router_id')->constrained()->cascadeOnDelete();
            $table->string('mac_address');
            $table->string('ip_address')->nullable();
            $table->string('hostname')->nullable();
            $table->string('type');
            $table->string('model')->nullable();
            $table->string('auth_type')->default('pppoe');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('status')->default('active');
            $table->timestamp('last_seen')->nullable();
            $table->timestamps();

            $table->unique(['mac_address', 'router_id']);
        });

        // Create ip_pools table
        Schema::create('ip_pools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('network');
            $table->string('netmask');
            $table->string('gateway');
            $table->string('range_start');
            $table->string('range_end');
            $table->string('type')->default('dynamic');
            $table->text('description')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['router_id', 'name']);
        });

        // Create ip_addresses table
        Schema::create('ip_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_pool_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address')->unique();
            $table->string('type')->default('dynamic');
            $table->string('status')->default('available');
            $table->timestamp('lease_start')->nullable();
            $table->timestamp('lease_end')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_addresses');
        Schema::dropIfExists('ip_pools');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('routers');
    }
};
