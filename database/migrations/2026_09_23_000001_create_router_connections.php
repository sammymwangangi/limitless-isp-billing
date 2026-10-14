<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('router_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tenant_id');
            $table->uuid('router_uuid')->unique();
            // Assigned by the platform operator, not supplied by an ISP web form.
            $table->string('source_ip', 45)->unique();
            $table->unsignedSmallInteger('https_port')->default(443);
            $table->string('api_username');
            $table->text('api_password');
            $table->text('certificate_pem');
            $table->text('radius_secret');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void { Schema::dropIfExists('router_connections'); }
};
