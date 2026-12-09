<?php

namespace Database\Factories;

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
            'duration_days' => fake()->randomElement([30, 90, 180, 365]),
            'included_hours' => null,
            'features' => fake()->boolean() ? implode("\n", fake()->words(3)) : null,
            'max_freeze_days' => fake()->numberBetween(0, 14),
            'is_active' => true,
        ];
    }

    /**
     * An hours bundle: the given hours to use within the duration.
     */
    public function hourBundle(int $hours = 10): static
    {
        return $this->state(fn (array $attributes) => [
            'included_hours' => $hours,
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
