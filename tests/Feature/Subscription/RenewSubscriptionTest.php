<?php

namespace Tests\Feature\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Renewing a subscription (AC-12, AC-13, D-07, D-25, D-26, BR-06), and paying a renewal.
 */
class RenewSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const ONLY_ACTIVE_OR_EXPIRED = 'Only an active or expired subscription can be renewed.';

    private const FROZEN = "This subscription is frozen or has a planned freeze, so it can't be renewed.";

    private const HOURLY = "Hourly subscriptions can't be frozen or renewed. For more time, add a new hourly subscription.";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    /**
     * The plan's current terms differ from the snapshots of the subscriptions below.
     */
    private function plan(array $attributes = []): Plan
    {
        return Plan::factory()->create(array_merge([
            'price' => '120.00',
            'duration_days' => 30,
            'max_freeze_days' => 10,
        ], $attributes));
    }

    /**
     * A paid subscription (nothing owed), active by default and ending 7 days from today.
     */
    private function subscription(array $attributes = [], string $state = 'active', ?Subscriber $subscriber = null, ?Plan $plan = null): Subscription
    {
        $factory = Subscription::factory()
            ->for($subscriber ?? Subscriber::factory()->create())
            ->for($plan ?? $this->plan());

        $subscription = ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create(array_merge(
            $state === 'active' ? ['starts_on' => '2026-11-17', 'ends_on' => '2026-12-16'] : [],
            ['price_snapshot' => '50.00', 'max_freeze_days_snapshot' => 7],
            $attributes
        ));

        Payment::factory()->for($subscription)->create(['amount' => $subscription->price_snapshot]);

        return $subscription;
    }

    private function renew(Subscription $subscription, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.renew', $subscription));
    }

    private function assertRefused(Subscription $subscription, string $message): void
    {
        $count = Subscription::count();

        $this->renew($subscription)
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrors(['renewal' => $message], null, 'renew-'.$subscription->id);

        $this->assertSame($count, Subscription::count());
    }

    private function pay(Subscription $subscription, string $amount, string $paidOn): TestResponse
    {
        return $this->actingAs(User::factory()->employee()->create())
            ->post(route('subscriptions.payments.store', $subscription), [
                'amount' => $amount,
                'paid_on' => $paidOn,
                'method' => 'cash',
                'reference' => '',
                'form_token' => (string) Str::uuid(),
            ]);
    }

    private function renewalOf(Subscription $subscription): Subscription
    {
        return Subscription::where('previous_subscription_id', $subscription->id)->sole();
    }

    // ---------------------------------------------------------------
    // Success
    // ---------------------------------------------------------------

    public function test_active_subscription_with_seven_days_left_renews_on_the_plans_current_terms(): void
    {
        $employee = User::factory()->employee()->create();
        $plan = $this->plan(['duration_days' => 60]);
        $old = $this->subscription(plan: $plan);

        $this->renew($old, $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $old->subscriber_id))
            ->assertSessionHas('success', 'Subscription Renewed Successfully');

        $renewal = $this->renewalOf($old);
        $this->assertSame(SubscriptionStatus::PendingPayment, $renewal->status);
        $this->assertSame($old->subscriber_id, $renewal->subscriber_id);
        $this->assertSame($plan->id, $renewal->plan_id);
        $this->assertSame('2026-12-17', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame('2027-02-14', $renewal->ends_on->format('Y-m-d'));
        $this->assertSame('120.00', $renewal->price_snapshot);
        $this->assertSame(60, $renewal->duration_days_snapshot);
        $this->assertSame(10, $renewal->max_freeze_days_snapshot);
        $this->assertSame($employee->id, $renewal->created_by);

        // AC-13: the old period and its payment stay as they were.
        $old->refresh();
        $this->assertSame(SubscriptionStatus::Active, $old->status);
        $this->assertSame('2026-12-16', $old->ends_on->format('Y-m-d'));
        $this->assertSame('50.00', $old->price_snapshot);
        $this->assertSame(1, $old->payments()->count());
        $this->assertSame('0.00', $old->remainingAmount());
    }

    public function test_expired_subscription_renews_from_today(): void
    {
        $old = $this->subscription(state: 'expired');

        $this->renew($old)->assertSessionHasNoErrors();

        $renewal = $this->renewalOf($old);
        $this->assertSame(SubscriptionStatus::PendingPayment, $renewal->status);
        $this->assertSame('2026-12-09', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-07', $renewal->ends_on->format('Y-m-d'));
        $this->assertSame(SubscriptionStatus::Expired, $old->fresh()->status);
    }

    public function test_active_period_whose_end_passed_before_the_nightly_update_is_expired_and_renewed_from_today(): void
    {
        $old = $this->subscription(['starts_on' => '2026-11-08', 'ends_on' => '2026-12-07']);

        $this->renew($old)->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::Expired, $old->fresh()->status);
        $renewal = $this->renewalOf($old);
        $this->assertSame('2026-12-09', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame(SubscriptionStatus::PendingPayment, $renewal->status);
    }

    /**
     * @return array<string, array{string, array<string, string>, string, SubscriptionStatus}>
     */
    public static function freeRenewals(): array
    {
        return [
            'active, starts later' => ['active', ['starts_on' => '2026-11-13', 'ends_on' => '2026-12-12'], '2026-12-13', SubscriptionStatus::Scheduled],
            'expired, starts today' => ['expired', [], '2026-12-09', SubscriptionStatus::Active],
        ];
    }

    #[DataProvider('freeRenewals')]
    public function test_free_plan_renewal_skips_the_payment_step(string $state, array $dates, string $startsOn, SubscriptionStatus $status): void
    {
        $old = $this->subscription($dates, $state, plan: $this->plan(['price' => '0.00']));

        $this->renew($old)->assertSessionHasNoErrors();

        $renewal = $this->renewalOf($old);
        $this->assertSame($startsOn, $renewal->starts_on->format('Y-m-d'));
        $this->assertSame($status, $renewal->status);
    }

    // ---------------------------------------------------------------
    // Paying a renewal
    // ---------------------------------------------------------------

    public function test_paying_a_renewal_in_full_schedules_it_when_it_starts_later(): void
    {
        $old = $this->subscription();
        $this->renew($old)->assertSessionHasNoErrors();
        $renewal = $this->renewalOf($old);

        $this->pay($renewal, '120.00', '2026-12-09')->assertSessionHasNoErrors();

        $renewal->refresh();
        $this->assertSame(SubscriptionStatus::Scheduled, $renewal->status);
        $this->assertSame('2026-12-17', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame(SubscriptionStatus::Active, $old->fresh()->status);
    }

    public function test_paying_a_renewal_that_starts_today_activates_it(): void
    {
        $old = $this->subscription(state: 'expired');
        $this->renew($old)->assertSessionHasNoErrors();
        $renewal = $this->renewalOf($old);

        $this->pay($renewal, '120.00', '2026-12-09')->assertSessionHasNoErrors();

        $renewal->refresh();
        $this->assertSame(SubscriptionStatus::Active, $renewal->status);
        $this->assertSame('2026-12-09', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-07', $renewal->ends_on->format('Y-m-d'));
    }

    public function test_renewal_paid_after_its_planned_start_starts_on_the_payment_day_and_keeps_its_length(): void
    {
        $old = $this->subscription(['starts_on' => '2026-11-11', 'ends_on' => '2026-12-10']);
        $this->renew($old)->assertSessionHasNoErrors();
        $renewal = $this->renewalOf($old);
        $this->assertSame('2026-12-11', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-09', $renewal->ends_on->format('Y-m-d'));

        $this->travelTo(Carbon::create(2026, 12, 20, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Expired, $old->fresh()->status);
        $this->assertSame(SubscriptionStatus::PendingPayment, $renewal->fresh()->status);

        $this->travelTo(Carbon::create(2026, 12, 20, 10, 0, 0));
        $this->pay($renewal, '100.00', '2026-12-20')->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::PendingPayment, $renewal->fresh()->status);
        $this->pay($renewal, '20.00', '2026-12-20')->assertSessionHasNoErrors();

        $renewal->refresh();
        $this->assertSame(SubscriptionStatus::Active, $renewal->status);
        $this->assertSame('2026-12-20', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-18', $renewal->ends_on->format('Y-m-d'));
    }

    public function test_renewal_paid_late_expires_the_old_period_when_the_nightly_update_missed_it(): void
    {
        $old = $this->subscription(['starts_on' => '2026-11-11', 'ends_on' => '2026-12-10']);
        $this->renew($old)->assertSessionHasNoErrors();
        $renewal = $this->renewalOf($old);

        // No nightly run since: the old period is still marked active.
        $this->travelTo(Carbon::create(2026, 12, 20, 10, 0, 0));
        $this->assertSame(SubscriptionStatus::Active, $old->fresh()->status);

        $this->pay($renewal, '120.00', '2026-12-20')->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::Active, $renewal->fresh()->status);
        $this->assertSame(SubscriptionStatus::Expired, $old->fresh()->status);
    }

    public function test_plain_subscription_paid_after_its_start_keeps_its_dates(): void
    {
        $subscription = Subscription::factory()->create([
            'price_snapshot' => '50.00',
            'starts_on' => '2026-12-09',
            'ends_on' => '2027-01-07',
        ]);

        $this->travelTo(Carbon::create(2026, 12, 15, 10, 0, 0));
        $this->pay($subscription, '50.00', '2026-12-15')->assertSessionHasNoErrors();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2026-12-09', $subscription->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-07', $subscription->ends_on->format('Y-m-d'));
    }

    // ---------------------------------------------------------------
    // Refusals
    // ---------------------------------------------------------------

    public function test_active_subscription_with_eight_days_left_is_refused_with_the_first_allowed_date(): void
    {
        $old = $this->subscription(['ends_on' => '2026-12-17']);

        $this->assertRefused($old, 'This subscription can be renewed from 2026-12-10.');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedStates(): array
    {
        return [
            'pending payment' => ['pendingPayment', self::ONLY_ACTIVE_OR_EXPIRED],
            'scheduled' => ['scheduled', self::ONLY_ACTIVE_OR_EXPIRED],
            'cancelled' => ['cancelled', self::ONLY_ACTIVE_OR_EXPIRED],
            'frozen' => ['frozen', self::FROZEN],
        ];
    }

    #[DataProvider('refusedStates')]
    public function test_subscription_in_a_state_that_cannot_be_renewed_is_refused(string $state, string $message): void
    {
        $old = $this->subscription(['starts_on' => '2026-11-17', 'ends_on' => '2026-12-12'], $state);

        $this->assertRefused($old, $message);
    }

    public function test_subscription_with_a_planned_freeze_is_refused(): void
    {
        $old = $this->subscription();
        SubscriptionFreeze::factory()->for($old)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-13', 'days' => 2]);

        $this->assertRefused($old, self::FROZEN);
    }

    public function test_second_renewal_is_refused_and_a_subscription_with_a_renewal_cannot_be_frozen(): void
    {
        $old = $this->subscription();
        $this->renew($old)->assertSessionHasNoErrors();

        $this->assertRefused($old, 'This subscription already has an open renewal.');

        $this->actingAs(User::factory()->employee()->create())
            ->post(route('subscriptions.freezes.store', $old), ['starts_on' => '2026-12-10', 'ends_on' => '2026-12-11'])
            ->assertSessionHasErrors(['freeze' => "This subscription has a renewal, so it can't be frozen."], null, 'freeze-'.$old->id);

        $this->assertSame(0, SubscriptionFreeze::count());
        $this->assertSame(SubscriptionStatus::Active, $old->fresh()->status);
    }

    public function test_period_whose_renewal_already_expired_is_refused(): void
    {
        $subscriber = Subscriber::factory()->create();
        $first = $this->subscription(['starts_on' => '2026-10-10', 'ends_on' => '2026-11-08'], 'expired', $subscriber);
        $this->subscription(['starts_on' => '2026-11-09', 'ends_on' => '2026-12-08', 'previous_subscription_id' => $first->id], 'expired', $subscriber);

        $this->assertRefused($first, 'This period was already renewed. Renew the latest period.');
    }

    public function test_older_expired_period_is_refused_when_a_newer_subscription_exists(): void
    {
        $subscriber = Subscriber::factory()->create();
        $older = $this->subscription(['starts_on' => '2026-10-10', 'ends_on' => '2026-11-08'], 'expired', $subscriber);
        $this->subscription(['starts_on' => '2026-11-09', 'ends_on' => '2026-12-08'], 'expired', $subscriber);

        $this->assertRefused($older, 'Only the latest period can be renewed.');
    }

    public function test_inactive_subscriber_is_refused(): void
    {
        $old = $this->subscription(subscriber: Subscriber::factory()->inactive()->create());

        $this->assertRefused($old, 'This subscriber is inactive.');
    }

    public function test_inactive_plan_is_refused(): void
    {
        $old = $this->subscription(plan: $this->plan(['is_active' => false]));

        $this->assertRefused($old, 'This plan is no longer active. Add a new subscription on an active plan once this one ends.');
    }

    public function test_money_owed_on_any_subscription_blocks_renewal_until_it_is_paid(): void
    {
        $subscriber = Subscriber::factory()->create();
        $owing = Subscription::factory()->for($subscriber)->expired()->create(['starts_on' => '2026-10-10', 'ends_on' => '2026-11-08', 'price_snapshot' => '80.00']);
        Payment::factory()->for($owing)->create(['amount' => '50.00']);
        // A cancelled subscription's balance isn't owed.
        Subscription::factory()->for($subscriber)->cancelled()->create(['starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', 'price_snapshot' => '40.00']);
        $old = $this->subscription(subscriber: $subscriber);
        $message = "The subscriber still owes \u{2066}30.00 ".config('app.currency')."\u{2069}. Record the remaining payments before renewing.";

        $this->assertRefused($old, $message);

        $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee($message)
            ->assertDontSee(route('subscriptions.renew', $old));

        Payment::factory()->for($owing)->create(['amount' => '30.00']);

        $this->renew($old)->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::PendingPayment, $this->renewalOf($old)->status);
    }

    // ---------------------------------------------------------------
    // Hourly subscriptions (D-36)
    // ---------------------------------------------------------------

    /**
     * A paid hourly subscription today, 10:00–12:00 unless $attributes say otherwise.
     */
    private function hourly(string $state, ?Subscriber $subscriber = null, array $attributes = []): Subscription
    {
        return Subscription::factory()
            ->for($subscriber ?? Subscriber::factory()->create())
            ->hourly()
            ->{$state}()
            ->create(array_merge(['starts_on' => '2026-12-09', 'ends_on' => '2026-12-09', 'price_snapshot' => '0.00'], $attributes));
    }

    #[DataProvider('hourlyStates')]
    public function test_hourly_subscription_cannot_be_renewed(string $state, array $attributes): void
    {
        $this->assertRefused($this->hourly($state, attributes: $attributes), self::HOURLY);
    }

    /**
     * @return array<string, array{string, array<string, Carbon>}>
     */
    public static function hourlyStates(): array
    {
        return [
            'active' => ['active', []],
            'expired' => ['expired', ['starts_at' => Carbon::create(2026, 12, 9, 7), 'ends_at' => Carbon::create(2026, 12, 9, 9)]],
        ];
    }

    #[DataProvider('dayStatesNextToHourly')]
    public function test_newer_hourly_subscription_neither_takes_nor_blocks_the_renewal_of_a_day_based_one(string $state, array $dates, string $hourlyState, array $hourlyAttributes): void
    {
        $subscriber = Subscriber::factory()->create();
        $day = $this->subscription($dates, $state, $subscriber);
        $hourly = $this->hourly($hourlyState, $subscriber, $hourlyAttributes);

        $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertViewHas('renewalRefusals', fn (array $refusals): bool => array_key_exists($day->id, $refusals) && $refusals[$day->id] === null && ! array_key_exists($hourly->id, $refusals))
            ->assertSee(route('subscriptions.renew', $day))
            ->assertDontSee(route('subscriptions.renew', $hourly));

        $this->renew($day)->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::PendingPayment, $this->renewalOf($day)->status);
    }

    /**
     * @return array<string, array{string, array<string, string>, string, array<string, Carbon>}>
     */
    public static function dayStatesNextToHourly(): array
    {
        return [
            'active day-based, active hourly' => ['active', [], 'active', []],
            'expired day-based, expired hourly' => [
                'expired', ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30'],
                'expired', ['starts_at' => Carbon::create(2026, 12, 9, 7), 'ends_at' => Carbon::create(2026, 12, 9, 9)],
            ],
        ];
    }

    public function test_day_based_subscription_whose_plan_became_hourly_cannot_be_renewed(): void
    {
        $plan = $this->plan();
        $old = $this->subscription(plan: $plan);
        // Only possible for data from before the unit lock (D-37).
        $plan->forceFill(['duration_unit' => 'hours', 'duration_hours' => 2, 'duration_days' => 1, 'max_freeze_days' => 0])->save();

        $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscribers.show', $old->subscriber_id))
            ->assertOk()
            ->assertDontSee(route('subscriptions.renew', $old));

        $this->assertRefused($old, self::HOURLY);
    }

    // ---------------------------------------------------------------
    // Guests
    // ---------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $old = $this->subscription();

        $this->post(route('subscriptions.renew', $old))->assertRedirect(route('login'));

        $this->assertSame(1, Subscription::count());
    }
}
