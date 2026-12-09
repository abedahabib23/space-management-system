<?php

namespace Database\Factories;

use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionUsage>
 */
class SubscriptionUsageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory()->active()->hourBundle(),
            'used_on' => today(),
            'minutes' => 60,
            'created_by' => User::factory(),
        ];
    }
}
