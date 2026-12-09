<?php

namespace Database\Factories;

use App\Enums\FreezeStatus;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionFreeze>
 */
class SubscriptionFreezeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory()->active(),
            'starts_on' => today()->addDay(),
            'ends_on' => today()->addDays(3),
            'days' => 3,
            'status' => FreezeStatus::Planned,
            'reason' => null,
            'performed_by' => User::factory(),
        ];
    }

    /**
     * A freeze in effect: started today, planned for 3 days.
     */
    public function running(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_on' => today(),
            'ends_on' => today()->addDays(2),
            'days' => 3,
            'status' => FreezeStatus::Running,
        ]);
    }

    /**
     * A freeze that ran its full 3 days and ended.
     */
    public function ended(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_on' => today()->subDays(5),
            'ends_on' => today()->subDays(3),
            'days' => 3,
            'status' => FreezeStatus::Ended,
        ]);
    }

    /**
     * A planned freeze that was cancelled before it started.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'days' => 0,
            'status' => FreezeStatus::Cancelled,
            'unfrozen_on' => today(),
        ]);
    }
}
