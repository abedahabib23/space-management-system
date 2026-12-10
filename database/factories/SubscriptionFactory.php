<?php

namespace Database\Factories;

use App\Enums\PlanDurationUnit;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'plan_id' => Plan::factory(),
            'created_by' => User::factory(),
            'price_snapshot' => '50.00',
            'duration_days_snapshot' => 30,
            'max_freeze_days_snapshot' => 7,
            'duration_unit_snapshot' => PlanDurationUnit::Days,
            'starts_on' => today(),
            'ends_on' => today()->addDays(29),
            'status' => SubscriptionStatus::PendingPayment,
        ];
    }

    /**
     * Indicate that the subscription is hourly: today from 10:00 to 12:00 (D-34).
     */
    public function hourly(): static
    {
        return $this->state(fn (array $attributes) => [
            'duration_unit_snapshot' => PlanDurationUnit::Hours,
            'duration_hours_snapshot' => 2,
            'duration_days_snapshot' => 1,
            'max_freeze_days_snapshot' => 0,
            'starts_on' => today(),
            'ends_on' => today(),
            'starts_at' => today()->setTime(10, 0),
            'ends_at' => today()->setTime(12, 0),
        ]);
    }

    /**
     * Indicate that the subscription is paid and starts later.
     */
    public function scheduled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Scheduled,
            'starts_on' => today()->addDays(7),
            'ends_on' => today()->addDays(36),
        ]);
    }

    /**
     * Indicate that the subscription is active.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Active,
        ]);
    }

    /**
     * Indicate that the subscription is frozen.
     */
    public function frozen(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Frozen,
        ]);
    }

    /**
     * Indicate that the subscription has expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Expired,
            'starts_on' => today()->subDays(30),
            'ends_on' => today()->subDay(),
        ]);
    }

    /**
     * Indicate that the subscription was cancelled.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Cancelled,
        ]);
    }
}
