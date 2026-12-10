<?php

namespace Tests\Feature\Subscription;

use App\Enums\FreezeStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Freezing and unfreezing a subscription through its routes (AC-10, AC-11, D-03, D-04, BR-07).
 * The daily command's part is in FreezeDailyCommandTest.
 */
class FreezeSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function subscription(array $attributes = []): Subscription
    {
        return Subscription::factory()->active()->create(array_merge([
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-30',
            'max_freeze_days_snapshot' => 7,
        ], $attributes));
    }

    private function freeze(Subscription $subscription, array $payload = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.freezes.store', $subscription), array_merge([
                'starts_on' => '2026-12-09',
                'ends_on' => '2026-12-11',
                'reason' => '',
            ], $payload));
    }

    private function unfreeze(SubscriptionFreeze $freeze, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.show', $freeze->subscription->subscriber_id))
            ->patch(route('freezes.unfreeze', $freeze));
    }

    private function assertRefused(TestResponse $response, Subscription $subscription, string $key, string $message): void
    {
        $response
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrors([$key => $message], null, 'freeze-'.$subscription->id);
    }

    // ---------------------------------------------------------------
    // Success
    // ---------------------------------------------------------------

    public function test_freeze_starting_today_freezes_the_subscription_at_once(): void
    {
        $employee = User::factory()->employee()->create();
        $other = User::factory()->admin()->create();
        $subscription = $this->subscription();

        $this->freeze($subscription, [
            'reason' => 'Travelling',
            'performed_by' => $other->id,
            'status' => 'ended',
            'days' => 1,
            'unfrozen_by' => $other->id,
        ], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success', 'Subscription Frozen Successfully');

        $freeze = SubscriptionFreeze::sole();
        $this->assertSame($subscription->id, $freeze->subscription_id);
        $this->assertSame(FreezeStatus::Running, $freeze->status);
        $this->assertSame('2026-12-09', $freeze->starts_on->format('Y-m-d'));
        $this->assertSame('2026-12-11', $freeze->ends_on->format('Y-m-d'));
        $this->assertSame(3, $freeze->days);
        $this->assertSame('Travelling', $freeze->reason);
        $this->assertSame($employee->id, $freeze->performed_by);
        $this->assertNull($freeze->unfrozen_by);
        $this->assertNull($freeze->unfrozen_on);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Frozen, $subscription->status);
        $this->assertSame('2026-12-30', $subscription->ends_on->format('Y-m-d'));
    }

    public function test_freeze_starting_later_is_planned_and_the_subscription_stays_active(): void
    {
        $subscription = $this->subscription();

        $this->freeze($subscription, ['starts_on' => '2026-12-12', 'ends_on' => '2026-12-14'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Freeze Scheduled Successfully');

        $freeze = SubscriptionFreeze::sole();
        $this->assertSame(FreezeStatus::Planned, $freeze->status);
        $this->assertSame(3, $freeze->days);
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    // ---------------------------------------------------------------
    // Refusals: subscription and subscriber
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function notActiveStates(): array
    {
        return [
            'pending payment' => ['pendingPayment'],
            'scheduled' => ['scheduled'],
            'frozen' => ['frozen'],
            'expired' => ['expired'],
            'cancelled' => ['cancelled'],
        ];
    }

    #[DataProvider('notActiveStates')]
    public function test_subscription_that_is_not_active_cannot_be_frozen(string $state): void
    {
        $factory = Subscription::factory();
        $subscription = ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create();
        $status = $subscription->status;

        $this->assertRefused($this->freeze($subscription), $subscription, 'freeze', 'Only an active subscription can be frozen.');

        $this->assertSame(0, SubscriptionFreeze::count());
        $this->assertSame($status, $subscription->fresh()->status);
    }

    public function test_inactive_subscriber_cannot_be_frozen(): void
    {
        $subscription = $this->subscription(['subscriber_id' => Subscriber::factory()->inactive()]);

        $this->assertRefused($this->freeze($subscription), $subscription, 'freeze', 'This subscriber is inactive.');

        $this->assertSame(0, SubscriptionFreeze::count());
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_plan_without_freeze_days_cannot_be_frozen(): void
    {
        $subscription = $this->subscription(['max_freeze_days_snapshot' => 0]);

        $this->assertRefused($this->freeze($subscription), $subscription, 'freeze', "This subscription's plan doesn't allow freezing.");

        $this->assertSame(0, SubscriptionFreeze::count());
    }

    public function test_hourly_subscription_cannot_be_frozen(): void
    {
        // Today 10:00–12:00, running now (D-36).
        $subscription = Subscription::factory()->hourly()->active()->create();

        $this->assertRefused(
            $this->freeze($subscription, ['starts_on' => '2026-12-09', 'ends_on' => '2026-12-09']),
            $subscription,
            'freeze',
            "Hourly subscriptions can't be frozen or renewed. For more time, add a new hourly subscription."
        );

        $this->assertSame(0, SubscriptionFreeze::count());
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    // ---------------------------------------------------------------
    // Refusals: dates
    // ---------------------------------------------------------------

    public function test_freeze_starting_before_today_is_refused(): void
    {
        $subscription = $this->subscription();

        $this->assertRefused(
            $this->freeze($subscription, ['starts_on' => '2026-12-08', 'ends_on' => '2026-12-10']),
            $subscription,
            'starts_on',
            'The freeze must start today or later.'
        );

        $this->assertSame(0, SubscriptionFreeze::count());
    }

    public function test_freeze_ending_before_it_starts_is_refused(): void
    {
        $subscription = $this->subscription();

        $this->assertRefused(
            $this->freeze($subscription, ['starts_on' => '2026-12-12', 'ends_on' => '2026-12-11']),
            $subscription,
            'ends_on',
            "The freeze can't end before it starts."
        );

        $this->assertSame(0, SubscriptionFreeze::count());
    }

    public function test_freeze_may_end_on_the_subscription_end_date_but_not_after_it(): void
    {
        $subscription = $this->subscription();

        $this->assertRefused(
            $this->freeze($subscription, ['starts_on' => '2026-12-28', 'ends_on' => '2026-12-31']),
            $subscription,
            'ends_on',
            "The freeze must end on or before the subscription's end date (2026-12-30)."
        );
        $this->assertSame(0, SubscriptionFreeze::count());

        $this->freeze($subscription, ['starts_on' => '2026-12-28', 'ends_on' => '2026-12-30'])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, SubscriptionFreeze::sole()->days);
    }

    public function test_invalid_input_is_refused_in_the_forms_error_bag(): void
    {
        $subscription = $this->subscription();

        $this->freeze($subscription, ['starts_on' => '09/12/2026', 'ends_on' => '', 'reason' => str_repeat('a', 501)])
            ->assertSessionHasErrors(['starts_on', 'ends_on', 'reason'], null, 'freeze-'.$subscription->id);

        $this->assertSame(0, SubscriptionFreeze::count());
    }

    // ---------------------------------------------------------------
    // Overlap and the D-04 total
    // ---------------------------------------------------------------

    public function test_freeze_overlapping_an_open_freeze_is_refused_and_a_cancelled_one_does_not_block(): void
    {
        $subscription = $this->subscription();
        SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-15', 'ends_on' => '2026-12-17', 'days' => 3]);
        SubscriptionFreeze::factory()->for($subscription)->cancelled()->create(['starts_on' => '2026-12-18', 'ends_on' => '2026-12-19']);

        // Touching either edge counts as an overlap (both end dates are frozen days).
        foreach ([['2026-12-13', '2026-12-15'], ['2026-12-17', '2026-12-18'], ['2026-12-16', '2026-12-16']] as [$from, $to]) {
            $this->assertRefused(
                $this->freeze($subscription, ['starts_on' => $from, 'ends_on' => $to]),
                $subscription,
                'starts_on',
                'This freeze overlaps another freeze of this subscription.'
            );
        }

        $this->assertSame(2, SubscriptionFreeze::count());

        // The day after the planned freeze, on the dates of the cancelled one.
        $this->freeze($subscription, ['starts_on' => '2026-12-18', 'ends_on' => '2026-12-19'])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, SubscriptionFreeze::count());
    }

    public function test_total_freeze_days_may_reach_the_plan_maximum_but_not_exceed_it(): void
    {
        $subscription = $this->subscription();
        // 3 used (ended) + 2 planned = 5 of 7; a cancelled freeze counts nothing.
        SubscriptionFreeze::factory()->for($subscription)->ended()->create(['starts_on' => '2026-12-02', 'ends_on' => '2026-12-04', 'days' => 3]);
        SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-13', 'days' => 2]);
        SubscriptionFreeze::factory()->for($subscription)->cancelled()->create(['starts_on' => '2026-12-20', 'ends_on' => '2026-12-26']);

        $this->assertRefused(
            $this->freeze($subscription, ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-22']),
            $subscription,
            'ends_on',
            'Only 2 of 7 freeze days are left.'
        );
        $this->assertSame(3, SubscriptionFreeze::count());

        $this->freeze($subscription, ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-21'])
            ->assertSessionHasNoErrors();
        $this->assertSame(7, $subscription->fresh()->freezeDaysUsed());

        $this->assertRefused(
            $this->freeze($subscription, ['starts_on' => '2026-12-25', 'ends_on' => '2026-12-25']),
            $subscription,
            'freeze',
            'All freeze days of this subscription are used.'
        );
        $this->assertSame(4, SubscriptionFreeze::count());
    }

    public function test_days_left_after_an_early_unfreeze_can_be_used_again(): void
    {
        $subscription = $this->subscription();

        $this->freeze($subscription, ['starts_on' => '2026-12-09', 'ends_on' => '2026-12-15'])->assertSessionHasNoErrors();
        $freeze = SubscriptionFreeze::sole();
        $this->assertSame(0, $subscription->fresh()->freezeDaysLeft());

        $this->travelTo(Carbon::create(2026, 12, 11, 10, 0, 0));
        $this->unfreeze($freeze)->assertSessionHasNoErrors();
        $this->assertSame(5, $subscription->fresh()->freezeDaysLeft());

        $this->assertRefused(
            $this->freeze($subscription, ['starts_on' => '2026-12-11', 'ends_on' => '2026-12-16']),
            $subscription,
            'ends_on',
            'Only 5 of 7 freeze days are left.'
        );

        $this->freeze($subscription, ['starts_on' => '2026-12-11', 'ends_on' => '2026-12-15'])
            ->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::Frozen, $subscription->fresh()->status);
        $this->assertSame(7, $subscription->fresh()->freezeDaysUsed());
    }

    // ---------------------------------------------------------------
    // Unfreeze and cancel a planned freeze
    // ---------------------------------------------------------------

    public function test_early_unfreeze_counts_the_days_before_today_and_moves_the_end_date(): void
    {
        $subscription = $this->subscription();
        $this->freeze($subscription, ['starts_on' => '2026-12-10', 'ends_on' => '2026-12-14'])->assertSessionHasNoErrors();
        $freeze = SubscriptionFreeze::sole();

        $this->travelTo(Carbon::create(2026, 12, 10, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Frozen, $subscription->fresh()->status);

        $this->travelTo(Carbon::create(2026, 12, 12, 10, 0, 0));
        $admin = User::factory()->admin()->create();

        $this->unfreeze($freeze, $admin)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success', 'Subscription Unfrozen Successfully');

        $freeze->refresh();
        $this->assertSame(FreezeStatus::Ended, $freeze->status);
        $this->assertSame(2, $freeze->days);
        $this->assertSame('2026-12-12', $freeze->unfrozen_on->format('Y-m-d'));
        $this->assertSame($admin->id, $freeze->unfrozen_by);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2027-01-01', $subscription->ends_on->format('Y-m-d'));
    }

    public function test_unfreezing_on_the_start_day_counts_no_days(): void
    {
        $subscription = $this->subscription();
        $this->freeze($subscription)->assertSessionHasNoErrors();
        $freeze = SubscriptionFreeze::sole();

        $this->unfreeze($freeze)->assertSessionHasNoErrors();

        $freeze->refresh();
        $this->assertSame(FreezeStatus::Ended, $freeze->status);
        $this->assertSame(0, $freeze->days);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2026-12-30', $subscription->ends_on->format('Y-m-d'));
    }

    public function test_unfreezing_after_the_planned_last_day_counts_no_more_than_the_planned_days(): void
    {
        $subscription = $this->subscription();
        $this->freeze($subscription)->assertSessionHasNoErrors();
        $freeze = SubscriptionFreeze::sole();

        // The daily command didn't run since; the freeze was planned for the 9th to the 11th.
        $this->travelTo(Carbon::create(2026, 12, 14, 10, 0, 0));
        $this->unfreeze($freeze)->assertSessionHasNoErrors();

        $this->assertSame(3, $freeze->fresh()->days);
        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2027-01-02', $subscription->ends_on->format('Y-m-d'));
    }

    public function test_cancelling_a_planned_freeze_counts_nothing_and_changes_nothing_else(): void
    {
        $employee = User::factory()->employee()->create();
        $subscription = $this->subscription();
        $freeze = SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-14', 'days' => 3]);

        $this->unfreeze($freeze, $employee)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Freeze Cancelled Successfully');

        $freeze->refresh();
        $this->assertSame(FreezeStatus::Cancelled, $freeze->status);
        $this->assertSame(0, $freeze->days);
        $this->assertSame('2026-12-09', $freeze->unfrozen_on->format('Y-m-d'));
        $this->assertSame($employee->id, $freeze->unfrozen_by);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2026-12-30', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame(7, $subscription->freezeDaysLeft());
    }

    public function test_a_freeze_that_already_ended_or_was_cancelled_cannot_be_unfrozen(): void
    {
        $subscription = $this->subscription();
        $this->freeze($subscription)->assertSessionHasNoErrors();
        $running = SubscriptionFreeze::sole();
        $this->unfreeze($running)->assertSessionHasNoErrors();

        $cancelled = SubscriptionFreeze::factory()->for($subscription)->cancelled()->create(['starts_on' => '2026-12-20', 'ends_on' => '2026-12-21']);

        foreach ([$running, $cancelled] as $freeze) {
            $this->unfreeze($freeze)
                ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
                ->assertSessionHasErrors(['freeze' => 'This freeze has already ended or been cancelled.'], null, 'unfreeze-'.$freeze->id);
        }

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2026-12-30', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame(0, $running->fresh()->days);
    }

    // ---------------------------------------------------------------
    // Guests
    // ---------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $subscription = $this->subscription();
        $freeze = SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-14']);

        $this->post(route('subscriptions.freezes.store', $subscription), ['starts_on' => '2026-12-09', 'ends_on' => '2026-12-10'])
            ->assertRedirect(route('login'));
        $this->patch(route('freezes.unfreeze', $freeze))->assertRedirect(route('login'));

        $this->assertSame(1, SubscriptionFreeze::count());
        $this->assertSame(FreezeStatus::Planned, $freeze->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }
}
