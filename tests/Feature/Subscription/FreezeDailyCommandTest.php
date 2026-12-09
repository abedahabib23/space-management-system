<?php

namespace Tests\Feature\Subscription;

use App\Enums\FreezeStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The freeze part of the daily `subscriptions:update-statuses` command (D-03, D-18):
 * it starts due planned freezes, ends finished ones (moving the end date by the frozen
 * days, both ends included), and runs between activation and expiry.
 */
class FreezeDailyCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 0, 5, 0));
    }

    private function runOn(int $month, int $day, int $year = 2026): void
    {
        $this->travelTo(Carbon::create($year, $month, $day, 0, 5, 0));
    }

    private function subscription(string $startsOn = '2026-12-01', string $endsOn = '2026-12-30', string $state = 'active'): Subscription
    {
        return Subscription::factory()->{$state}()->create(['starts_on' => $startsOn, 'ends_on' => $endsOn]);
    }

    public function test_planned_freeze_starts_on_its_first_day_and_ends_after_its_last_day_counting_both_ends(): void
    {
        $subscription = $this->subscription();
        $freeze = SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-14', 'days' => 5]);

        $this->artisan('subscriptions:update-statuses')->expectsOutput('Started 0 freezes, ended 0 freezes.')->assertSuccessful();
        $this->assertSame(FreezeStatus::Planned, $freeze->fresh()->status);

        $this->runOn(12, 10);
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Started 1 freezes, ended 0 freezes.')->assertSuccessful();
        $this->assertSame(FreezeStatus::Running, $freeze->fresh()->status);
        $this->assertSame(SubscriptionStatus::Frozen, $subscription->fresh()->status);

        // The last frozen day.
        $this->runOn(12, 14);
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Started 0 freezes, ended 0 freezes.')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Frozen, $subscription->fresh()->status);

        $this->runOn(12, 15);
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Started 0 freezes, ended 1 freezes.')->assertSuccessful();

        $freeze->refresh();
        $this->assertSame(FreezeStatus::Ended, $freeze->status);
        $this->assertSame(5, $freeze->days);
        $this->assertNull($freeze->unfrozen_on);
        $this->assertNull($freeze->unfrozen_by);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2027-01-04', $subscription->ends_on->format('Y-m-d'));

        // A second run on the same day changes nothing more.
        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 0, expired 0.')
            ->expectsOutput('Started 0 freezes, ended 0 freezes.')
            ->assertSuccessful();

        $this->assertSame('2027-01-04', $subscription->fresh()->ends_on->format('Y-m-d'));
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
        $this->assertSame(5, $freeze->fresh()->days);
    }

    public function test_freezes_end_before_expiry_so_the_moved_end_date_keeps_the_subscription_active(): void
    {
        // Ends on the 10th; frozen from the 8th to the 10th, so it now ends on the 13th.
        $subscription = $this->subscription('2026-11-11', '2026-12-10', 'frozen');
        $freeze = SubscriptionFreeze::factory()->for($subscription)->running()->create(['starts_on' => '2026-12-08', 'ends_on' => '2026-12-10', 'days' => 3]);

        $this->runOn(12, 11);
        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 0, expired 0.')
            ->expectsOutput('Started 0 freezes, ended 1 freezes.')
            ->assertSuccessful();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2026-12-13', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame(FreezeStatus::Ended, $freeze->fresh()->status);

        $this->runOn(12, 14);
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Activated 0, expired 1.')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);
    }

    public function test_missed_days_are_caught_up_in_one_run(): void
    {
        $subscription = $this->subscription();
        $first = SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-11', 'days' => 2]);
        $second = SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-13', 'ends_on' => '2026-12-14', 'days' => 2]);

        // The command didn't run from the 9th until the 20th.
        $this->runOn(12, 20);
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Started 2 freezes, ended 2 freezes.')->assertSuccessful();

        $this->assertSame(FreezeStatus::Ended, $first->fresh()->status);
        $this->assertSame(FreezeStatus::Ended, $second->fresh()->status);
        $this->assertSame(2, $first->fresh()->days);
        $this->assertSame(2, $second->fresh()->days);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2027-01-03', $subscription->ends_on->format('Y-m-d'));
    }

    public function test_catch_up_expires_a_subscription_whose_moved_end_date_also_passed(): void
    {
        $subscription = $this->subscription('2026-11-13', '2026-12-12');
        SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-12', 'days' => 3]);

        $this->runOn(12, 20);
        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 0, expired 1.')
            ->expectsOutput('Started 1 freezes, ended 1 freezes.')
            ->assertSuccessful();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->status);
        $this->assertSame('2026-12-15', $subscription->ends_on->format('Y-m-d'));
    }

    public function test_frozen_subscription_is_not_expired(): void
    {
        $subscription = $this->subscription('2026-11-08', '2026-12-07', 'frozen');

        $this->artisan('subscriptions:update-statuses')->expectsOutput('Activated 0, expired 0.')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Frozen, $subscription->fresh()->status);
    }
}
