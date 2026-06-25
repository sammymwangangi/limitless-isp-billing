<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');           // Starter, Growth, Scale
            $table->string('slug')->unique(); // starter, growth, scale
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->string('price_unit')->nullable(); // 'per_subscriber', 'flat', 'revenue_share'
            $table->integer('max_subscribers')->nullable(); // null = unlimited
            $table->integer('trial_days')->default(14);
            $table->boolean('is_active')->default(true);
            $table->json('features')->nullable(); // feature flags
            $table->timestamps();
        });

        // Seed default plans
        DB::table('plans')->insert([
            [
                'name'             => 'Trial',
                'slug'             => 'trial',
                'description'      => '14-day free trial — no credit card required.',
                'price_monthly'    => 0,
                'price_unit'       => 'flat',
                'max_subscribers'  => 50,
                'trial_days'       => 14,
                'is_active'        => true,
                'features'         => json_encode(['mikrotik' => true, 'sms' => true, 'mpesa' => true]),
                'created_at'       => now(),
                'updated_at'       => now(),
            ],
            [
                'name'             => 'Starter',
                'slug'             => 'starter',
                'description'      => 'Up to 50 active subscribers.',
                'price_monthly'    => 2000,
                'price_unit'       => 'flat',
                'max_subscribers'  => 50,
                'trial_days'       => 14,
                'is_active'        => true,
                'features'         => json_encode(['mikrotik' => true, 'sms' => true, 'mpesa' => true]),
                'created_at'       => now(),
                'updated_at'       => now(),
            ],
            [
                'name'             => 'Growth',
                'slug'             => 'growth',
                'description'      => '51–500 subscribers at $0.25/subscriber/month.',
                'price_monthly'    => 0,
                'price_unit'       => 'per_subscriber',
                'max_subscribers'  => 500,
                'trial_days'       => 14,
                'is_active'        => true,
                'features'         => json_encode(['mikrotik' => true, 'sms' => true, 'mpesa' => true, 'custom_domain' => false]),
                'created_at'       => now(),
                'updated_at'       => now(),
            ],
            [
                'name'             => 'Scale',
                'slug'             => 'scale',
                'description'      => '500+ subscribers — negotiated pricing with SLA.',
                'price_monthly'    => 0,
                'price_unit'       => 'negotiated',
                'max_subscribers'  => null,
                'trial_days'       => 14,
                'is_active'        => true,
                'features'         => json_encode(['mikrotik' => true, 'sms' => true, 'mpesa' => true, 'custom_domain' => true, 'sla' => true]),
                'created_at'       => now(),
                'updated_at'       => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
