<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SMS>
 */
class SMSFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id'     => null,
            'message'         => fake()->sentence(),
            'recipient'       => '254' . fake()->numerify('#########'),
            'status'          => 'pending',
            'type'            => fake()->randomElement(['custom', 'bulk', 'payment_reminder']),
            'message_id'      => null,
            'delivery_status' => null,
            'sent_at'         => null,
            'error_message'   => null,
        ];
    }
}
