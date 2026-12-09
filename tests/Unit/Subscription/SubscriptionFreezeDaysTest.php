<?php

namespace Tests\Unit\Subscription;

use App\Enums\FreezeStatus;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Freeze day counting (D-03, D-04): both end dates count, and the days of every freeze
 * that isn't cancelled are taken from the plan's maximum.
 */
class SubscriptionFreezeDaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    public function test_planned_days_count_both_end_dates(): void
    {
        $freeze = new SubscriptionFreeze;
        $freeze->starts_on = '2026-12-10';
        $freeze->ends_on = '2026-12-14';
        $this->assertSame(5, $freeze->plannedDays());

        $freeze->ends_on = '2026-12-10';
        $this->assertSame(1, $freeze->plannedDays());

        // Across a month end.
        $freeze->starts_on = '2026-12-30';
        $freeze->ends_on = '2027-01-02';
        $this->assertSame(4, $freeze->plannedDays());
    }

    public function test_open_statuses_are_planned_and_running(): void
    {
        $this->assertSame([FreezeStatus::Planned, FreezeStatus::Running], FreezeStatus::open());
    }

    public function test_days_used_skip_cancelled_freezes_with_or_without_the_loaded_relation(): void
    {
        $subscription = Subscription::factory()->active()->create(['max_freeze_days_snapshot' => 10]);
        SubscriptionFreeze::factory()->for($subscription)->ended()->create(['days' => 2]);
        SubscriptionFreeze::factory()->for($subscription)->running()->create(['days' => 3]);
        SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => today()->addDays(5), 'ends_on' => today()->addDays(5), 'days' => 1]);
        SubscriptionFreeze::factory()->for($subscription)->cancelled()->create(['starts_on' => today()->addDays(7), 'ends_on' => today()->addDays(9)]);
        // Another subscription's freeze doesn't count.
        SubscriptionFreeze::factory()->ended()->create(['days' => 4]);

        $fresh = Subscription::findOrFail($subscription->id);
        $this->assertSame(6, $fresh->freezeDaysUsed());
        $this->assertSame(4, $fresh->freezeDaysLeft());

        $loaded = Subscription::with('freezes')->findOrFail($subscription->id);
        $this->assertSame(6, $loaded->freezeDaysUsed());
        $this->assertSame(4, $loaded->freezeDaysLeft());
    }

    public function test_days_left_never_go_below_zero(): void
    {
        $subscription = Subscription::factory()->active()->create(['max_freeze_days_snapshot' => 2]);
        SubscriptionFreeze::factory()->for($subscription)->ended()->create(['days' => 3]);

        $this->assertSame(0, $subscription->freezeDaysLeft());
    }
}
