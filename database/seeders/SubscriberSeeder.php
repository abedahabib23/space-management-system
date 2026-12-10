<?php

namespace Database\Seeders;

use App\Models\Subscriber;
use Illuminate\Database\Seeder;

/**
 * Demo subscribers (local only): 30, with Arabic names; the last two are deactivated.
 * SubscriptionSeeder gives each one a scenario by position, so this seeder only runs
 * on an empty table.
 */
class SubscriberSeeder extends Seeder
{
    public const COUNT = 30;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('SubscriberSeeder: demo data is never seeded in production.');

            return;
        }

        if (Subscriber::withTrashed()->exists()) {
            $this->command?->warn('SubscriberSeeder: subscribers already exist; skipped.');

            return;
        }

        $arabic = fake('ar_SA');

        foreach (range(1, self::COUNT) as $number) {
            $factory = Subscriber::factory();

            ($number > self::COUNT - 2 ? $factory->inactive() : $factory)->create([
                'full_name' => $arabic->firstName().' '.$arabic->lastName(),
                'notes' => $number % 7 === 0 ? 'Prefers a desk near the window.' : null,
            ]);
        }
    }
}
