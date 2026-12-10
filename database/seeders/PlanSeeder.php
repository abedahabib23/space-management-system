<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Demo plans (local only): monthly desks, a quarterly office, a day pass, two hourly
 * plans and one deactivated plan. A plan whose name is already taken is skipped.
 */
class PlanSeeder extends Seeder
{
    public const HOT_DESK = 'Hot desk — monthly';

    public const DEDICATED_DESK = 'Dedicated desk — monthly';

    public const PRIVATE_OFFICE = 'Private office — quarterly';

    public const DAY_PASS = 'Day pass';

    public const OLD_WEEKLY = 'Hot desk — weekly (old)';

    public const MEETING_ROOM = 'Meeting room — 2 hours';

    public const FOCUS_DESK = 'Focus desk — 4 hours';

    /**
     * @var list<array{name: string, price: string, duration_days: int, max_freeze_days: int, features: ?string, is_active: bool, duration_unit?: string, duration_hours?: int}>
     */
    private const PLANS = [
        ['name' => self::HOT_DESK, 'price' => '45.00', 'duration_days' => 30, 'max_freeze_days' => 7, 'features' => "Any free desk\nWi-Fi\nCoffee and tea", 'is_active' => true],
        ['name' => self::DEDICATED_DESK, 'price' => '150.00', 'duration_days' => 30, 'max_freeze_days' => 10, 'features' => "Your own desk\nLocker\nWi-Fi\nMeeting room 2h a week", 'is_active' => true],
        ['name' => self::PRIVATE_OFFICE, 'price' => '1200.00', 'duration_days' => 90, 'max_freeze_days' => 14, 'features' => "Private office for 4\nMail handling\nMeeting room 5h a week", 'is_active' => true],
        ['name' => self::DAY_PASS, 'price' => '15.00', 'duration_days' => 1, 'max_freeze_days' => 0, 'features' => 'One day, any free desk', 'is_active' => true],
        ['name' => self::OLD_WEEKLY, 'price' => '15.00', 'duration_days' => 7, 'max_freeze_days' => 0, 'features' => null, 'is_active' => false],
        // Hourly plans last one day and can't be frozen (D-33).
        ['name' => self::MEETING_ROOM, 'price' => '20.00', 'duration_unit' => 'hours', 'duration_hours' => 2, 'duration_days' => 1, 'max_freeze_days' => 0, 'features' => "Meeting room for 6\nScreen and whiteboard", 'is_active' => true],
        ['name' => self::FOCUS_DESK, 'price' => '30.00', 'duration_unit' => 'hours', 'duration_hours' => 4, 'duration_days' => 1, 'max_freeze_days' => 0, 'features' => "Quiet desk\nWi-Fi", 'is_active' => true],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('PlanSeeder: demo data is never seeded in production.');

            return;
        }

        foreach (self::PLANS as $data) {
            if (Plan::nameTaken($data['name'])) {
                continue;
            }

            $plan = new Plan;
            $plan->forceFill($data)->save();
        }
    }
}
