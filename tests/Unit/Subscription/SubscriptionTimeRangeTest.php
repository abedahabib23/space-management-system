<?php

namespace Tests\Unit\Subscription;

use App\Enums\PlanDurationUnit;
use App\Models\Subscription;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Subscription::timeRange() (D-34): the hours of an hourly subscription, with an end at
 * midnight shown as 24:00; nothing for a day-based one.
 */
class SubscriptionTimeRangeTest extends TestCase
{
    private function hourly(string $startsAt, string $endsAt): Subscription
    {
        $subscription = new Subscription;
        $subscription->duration_unit_snapshot = PlanDurationUnit::Hours;
        $subscription->starts_at = Carbon::parse($startsAt);
        $subscription->ends_at = Carbon::parse($endsAt);

        return $subscription;
    }

    public function test_hourly_subscription_shows_its_start_and_end_time(): void
    {
        $this->assertSame('10:00–12:00', $this->hourly('2026-12-09 10:00', '2026-12-09 12:00')->timeRange());
        $this->assertSame('09:30–10:30', $this->hourly('2026-12-09 09:30', '2026-12-09 10:30')->timeRange());
    }

    public function test_an_end_at_midnight_is_shown_as_24_00(): void
    {
        $this->assertSame('22:00–24:00', $this->hourly('2026-12-09 22:00', '2026-12-10 00:00')->timeRange());
    }

    public function test_day_based_subscription_has_no_time_range(): void
    {
        $subscription = new Subscription;
        $subscription->duration_unit_snapshot = PlanDurationUnit::Days;
        $subscription->starts_on = '2026-12-09';
        $subscription->ends_on = '2027-01-07';

        $this->assertNull($subscription->timeRange());
    }
}
