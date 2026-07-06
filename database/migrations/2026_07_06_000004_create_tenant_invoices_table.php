<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central ledger of what each ISP (tenant) owes the PLATFORM — setup fees and
 * monthly subscription charges. Distinct from the per-tenant customer invoices
 * that live inside each tenant database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->string('plan_slug')->nullable();
            $table->string('type');                     // setup | subscription
            $table->string('description')->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->date('period_start')->nullable();   // null for one-off setup fees
            $table->date('period_end')->nullable();
            $table->date('due_date');
            $table->string('status')->default('pending'); // pending | paid | overdue | void
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method')->nullable(); // manual | mpesa (hybrid: pluggable)
            $table->string('payment_reference')->nullable();
            $table->timestamps();

            // One subscription charge per tenant per billing period.
            $table->unique(['tenant_id', 'type', 'period_start'], 'tenant_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_invoices');
    }
};
