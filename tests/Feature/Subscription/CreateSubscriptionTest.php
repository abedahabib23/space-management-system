<?php

namespace Tests\Feature\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const D06_ERROR = 'This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function plan(array $attributes = []): Plan
    {
        return Plan::factory()->create(array_merge([
            'price' => '120.50',
            'duration_days' => 30,
            'max_freeze_days' => 5,
        ], $attributes));
    }

    private function store(Subscriber $subscriber, array $payload, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.subscriptions.create', $subscriber))
            ->post(route('subscribers.subscriptions.store', $subscriber), $payload);
    }

    // ---------------------------------------------------------------
    // AC-1: employee creates a subscriber, then a subscription
    // ---------------------------------------------------------------

    public function test_employee_creates_a_subscriber_then_a_pending_subscription_with_plan_snapshots(): void
    {
        $employee = User::factory()->employee()->create();
        $plan = $this->plan();

        $this->actingAs($employee)
            ->post(route('subscribers.store'), ['full_name' => 'Ahmad Ali', 'phone' => '0791234567'])
            ->assertSessionHasNoErrors();
        $subscriber = Subscriber::where('phone', '0791234567')->firstOrFail();

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk()
            ->assertViewIs('subscriptions.create')
            ->assertSee($plan->name);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-15'], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHas('success');

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('2026-12-15', $subscription->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-13', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame('120.50', $subscription->price_snapshot);
        $this->assertSame(30, $subscription->duration_days_snapshot);
        $this->assertSame(5, $subscription->max_freeze_days_snapshot);
        $this->assertSame($employee->id, $subscription->created_by);
        $this->assertNull($subscription->previous_subscription_id);

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee($plan->name)
            ->assertSee('2027-01-13')
            ->assertSee('Pending payment');
    }

    public function test_one_day_plan_starts_and_ends_on_the_same_day(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->plan(['duration_days' => 1, 'max_freeze_days' => 0]);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-09', $subscriber->subscriptions()->sole()->ends_on->format('Y-m-d'));
    }

    #[DataProvider('freePlanStarts')]
    public function test_free_plan_skips_the_payment_step(string $startsOn, SubscriptionStatus $status): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->plan(['price' => '0.00']);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => $startsOn])->assertSessionHasNoErrors();

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame($status, $subscription->status);
        $this->assertSame('0.00', $subscription->remainingAmount());
        $this->assertFalse($subscription->canReceivePayment());
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * @return array<string, array{string, SubscriptionStatus}>
     */
    public static function freePlanStarts(): array
    {
        return [
            'starting today becomes active' => ['2026-12-09', SubscriptionStatus::Active],
            'starting later becomes scheduled' => ['2026-12-15', SubscriptionStatus::Scheduled],
        ];
    }

    // ---------------------------------------------------------------
    // D-18: start date
    // ---------------------------------------------------------------

    public function test_start_date_today_is_accepted_and_yesterday_is_refused(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->plan();

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-08'])
            ->assertRedirect(route('subscribers.subscriptions.create', $subscriber))
            ->assertSessionHasErrors(['starts_on' => 'The start date must be today or later.']);
        $this->assertDatabaseCount('subscriptions', 0);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-01-07', $subscriber->subscriptions()->sole()->ends_on->format('Y-m-d'));
    }

    // ---------------------------------------------------------------
    // Posted values that must be ignored
    // ---------------------------------------------------------------

    public function test_posted_price_status_dates_snapshots_and_owner_are_ignored(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $other = Subscriber::factory()->create();
        $admin = User::factory()->admin()->create();
        $plan = $this->plan();

        $this->store($subscriber, [
            'plan_id' => $plan->id,
            'starts_on' => '2026-12-09',
            'price' => '1.00',
            'price_snapshot' => '1.00',
            'duration_days_snapshot' => 999,
            'max_freeze_days_snapshot' => 999,
            'status' => 'active',
            'ends_on' => '2030-01-01',
            'subscriber_id' => $other->id,
            'created_by' => $admin->id,
        ], $employee)->assertSessionHasNoErrors();

        $subscription = Subscription::sole();
        $this->assertSame($subscriber->id, $subscription->subscriber_id);
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
        $this->assertSame('120.50', $subscription->price_snapshot);
        $this->assertSame(30, $subscription->duration_days_snapshot);
        $this->assertSame(5, $subscription->max_freeze_days_snapshot);
        $this->assertSame('2027-01-07', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame($employee->id, $subscription->created_by);
        $this->assertSame(0, $other->subscriptions()->count());
    }

    // ---------------------------------------------------------------
    // Plan and subscriber must be active
    // ---------------------------------------------------------------

    public function test_inactive_plan_is_refused(): void
    {
        $subscriber = Subscriber::factory()->create();
        $inactive = Plan::factory()->inactive()->create();

        $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk()
            ->assertDontSee($inactive->name);

        $this->store($subscriber, ['plan_id' => $inactive->id, 'starts_on' => '2026-12-09'])
            ->assertSessionHasErrors(['plan_id' => 'This plan is not active.']);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_unknown_plan_id_is_refused(): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->store($subscriber, ['plan_id' => 999999, 'starts_on' => '2026-12-09'])
            ->assertSessionHasErrors('plan_id');

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_inactive_subscriber_cannot_get_a_subscription(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->inactive()->create();
        $plan = $this->plan();

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHasErrors(['subscription' => 'This subscriber is inactive.']);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'], $employee)
            ->assertSessionHasErrors(['subscription' => 'This subscriber is inactive.']);
        $this->assertDatabaseCount('subscriptions', 0);

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertDontSee(route('subscribers.subscriptions.create', $subscriber));
    }

    // ---------------------------------------------------------------
    // AC-3: snapshots don't follow later plan changes
    // ---------------------------------------------------------------

    public function test_changing_the_plan_after_creation_leaves_the_subscription_unchanged(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->plan(['name' => 'Gold']);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'])->assertSessionHasNoErrors();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('plans.update', $plan), [
                'name' => 'Gold',
                'price' => '300.00',
                'duration_days' => 90,
                'max_freeze_days' => 10,
                'features' => null,
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame('300.00', $plan->fresh()->price);

        $subscription = Subscription::sole();
        $this->assertSame('120.50', $subscription->price_snapshot);
        $this->assertSame(30, $subscription->duration_days_snapshot);
        $this->assertSame(5, $subscription->max_freeze_days_snapshot);
        $this->assertSame('2027-01-07', $subscription->ends_on->format('Y-m-d'));
    }

    // ---------------------------------------------------------------
    // Hours bundle snapshot
    // ---------------------------------------------------------------

    public function test_hours_bundle_plan_is_copied_as_minutes_and_day_plan_has_none(): void
    {
        $bundleSubscriber = Subscriber::factory()->create();
        $daySubscriber = Subscriber::factory()->create();
        $bundle = $this->plan(['included_hours' => 10]);
        $dayPlan = $this->plan();

        $this->store($bundleSubscriber, ['plan_id' => $bundle->id, 'starts_on' => '2026-12-09'])->assertSessionHasNoErrors();
        $this->store($daySubscriber, ['plan_id' => $dayPlan->id, 'starts_on' => '2026-12-09', 'included_minutes_snapshot' => 999])
            ->assertSessionHasNoErrors();

        $this->assertSame(600, $bundleSubscriber->subscriptions()->sole()->included_minutes_snapshot);
        $this->assertNull($daySubscriber->subscriptions()->sole()->included_minutes_snapshot);
    }

    public function test_changing_the_plans_hours_later_leaves_the_minutes_snapshot(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->plan(['name' => 'Bundle', 'included_hours' => 10]);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'])->assertSessionHasNoErrors();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('plans.update', $plan), [
                'name' => 'Bundle',
                'price' => '120.50',
                'duration_days' => 30,
                'max_freeze_days' => 5,
                'included_hours' => 40,
                'features' => null,
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(40, $plan->fresh()->included_hours);

        $this->assertSame(600, Subscription::sole()->included_minutes_snapshot);
    }

    // ---------------------------------------------------------------
    // AC-4 / D-06: one current subscription at a time
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function blockingStates(): array
    {
        return [
            'pending payment' => ['pendingPayment'],
            'scheduled' => ['scheduled'],
            'active' => ['active'],
            'frozen' => ['frozen'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function finishedStates(): array
    {
        return [
            'expired' => ['expired'],
            'cancelled' => ['cancelled'],
        ];
    }

    private function existingSubscription(Subscriber $subscriber, string $state): Subscription
    {
        $factory = Subscription::factory()->for($subscriber);

        return ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create();
    }

    #[DataProvider('blockingStates')]
    public function test_second_subscription_is_refused_while_one_is_current(string $state): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $existing = $this->existingSubscription($subscriber, $state);
        $plan = $this->plan();

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertDontSee(route('subscribers.subscriptions.create', $subscriber));

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHasErrors(['subscription' => self::D06_ERROR]);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-20'], $employee)
            ->assertSessionHasErrors(['subscription' => self::D06_ERROR]);

        $this->assertSame([$existing->id], $subscriber->subscriptions()->pluck('id')->all());
    }

    #[DataProvider('finishedStates')]
    public function test_new_subscription_is_allowed_when_the_previous_one_is_finished(string $state): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $previous = $this->existingSubscription($subscriber, $state);
        // Paid in full, so nothing is owed (BR-06 also refuses a new subscription).
        Payment::factory()->for($previous)->create(['amount' => $previous->price_snapshot]);
        $plan = $this->plan();

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee(route('subscribers.subscriptions.create', $subscriber));

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscriber));

        $this->assertSame(2, $subscriber->subscriptions()->count());
        $this->assertSame(1, $subscriber->subscriptions()->where('status', SubscriptionStatus::PendingPayment->value)->count());
    }

    public function test_new_subscription_is_refused_while_money_is_owed_and_allowed_once_paid(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $owing = Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '80.00']);
        Payment::factory()->for($owing)->create(['amount' => '50.00']);
        // A cancelled subscription's balance isn't owed.
        Subscription::factory()->for($subscriber)->cancelled()->create(['price_snapshot' => '40.00', 'starts_on' => today()->subDays(90)]);
        $plan = $this->plan();
        $owed = "The subscriber still owes \u{2066}30.00 ".config('app.currency')."\u{2069}. Record the remaining payments before adding a subscription.";

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee($owed)
            ->assertDontSee(route('subscribers.subscriptions.create', $subscriber));

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHasErrors(['subscription' => $owed]);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'], $employee)
            ->assertSessionHasErrors(['subscription' => $owed]);
        $this->assertSame(2, $subscriber->subscriptions()->count());

        Payment::factory()->for($owing)->create(['amount' => '30.00']);

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk();

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09'], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscriber));
        $this->assertSame(3, $subscriber->subscriptions()->count());
    }

    public function test_another_subscribers_current_subscription_does_not_block(): void
    {
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->active()->create();

        $this->store($subscriber, ['plan_id' => $this->plan()->id, 'starts_on' => '2026-12-09'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $subscriber->subscriptions()->count());
    }

    // ---------------------------------------------------------------
    // Arabic
    // ---------------------------------------------------------------

    public function test_one_current_subscription_refusal_renders_in_arabic(): void
    {
        app()->setLocale('ar');
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->create();

        $this->actingAs(User::factory()->employee()->create())
            ->followingRedirects()
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk()
            ->assertViewIs('subscribers.show')
            ->assertSee('لدى هذا المشترك اشتراك حالي (بانتظار الدفع أو مجدول أو فعّال أو مجمّد).');
    }

    // ---------------------------------------------------------------
    // Guests
    // ---------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->get(route('subscribers.subscriptions.create', $subscriber))->assertRedirect(route('login'));
        $this->post(route('subscribers.subscriptions.store', $subscriber), ['plan_id' => $this->plan()->id, 'starts_on' => '2026-12-09'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('subscriptions', 0);
    }
}
