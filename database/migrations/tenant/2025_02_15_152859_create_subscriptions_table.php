<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->foreignId('package_id')->constrained();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status'); // active, suspended, cancelled
            $table->decimal('price', 10, 2);
            $table->bigInteger('data_used_mb')->default(0);
            $table->timestamp('last_billing_date')->nullable();
            $table->timestamp('next_billing_date');
            $table->json('custom_attributes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
