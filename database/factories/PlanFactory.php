<?php

namespace Database\Factories;

use App\Enums\PlanDurationUnit;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)).' Plan',
            'price' => number_format(fake()->randomFloat(2, 10, 500), 2, '.', ''),
            'duration_unit' => PlanDurationUnit::Days,
            'duration_days' => fake()->randomElement([30, 90, 180, 365]),
            'duration_hours' => null,
            'features' => fake()->boolean() ? implode("\n", fake()->words(3)) : null,
            'max_freeze_days' => fake()->numberBetween(0, 14),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the plan is counted in hours (one day, no freezing — D-33).
     */
    public function hourly(int $hours = 2): static
    {
        return $this->state(fn (array $attributes) => [
            'duration_unit' => PlanDurationUnit::Hours,
            'duration_hours' => $hours,
            'duration_days' => 1,
            'max_freeze_days' => 0,
        ]);
    }

    /**
     * Indicate that the plan is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
