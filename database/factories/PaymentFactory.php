<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'recorded_by' => User::factory(),
            'amount' => '10.00',
            'paid_on' => today(),
            'method' => PaymentMethod::Cash,
            'reference' => null,
            'form_token' => (string) Str::uuid(),
            'status' => PaymentStatus::Confirmed,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Confirmed,
            'voided_by' => null,
            'voided_at' => null,
            'void_reason' => null,
        ]);
    }

    public function voided(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Voided,
            'voided_by' => User::factory(),
            'voided_at' => now(),
            'void_reason' => 'Recorded by mistake.',
        ]);
    }
}
