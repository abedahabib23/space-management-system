<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database: the Admin from .env always; demo data only outside
     * production. The demo seeders run in this order because each one builds on the last.
     */
    public function run(): void
    {
        $this->call(AdminSeeder::class);

        if (app()->isProduction()) {
            return;
        }

        $this->call([
            UserSeeder::class,
            PlanSeeder::class,
            SubscriberSeeder::class,
            SubscriptionSeeder::class,
            PaymentSeeder::class,
            SubscriptionFreezeSeeder::class,
        ]);
    }
}
