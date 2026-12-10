<?php

namespace Tests\Feature\Subscription;

use App\Enums\PlanDurationUnit;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Adding a subscription on an hourly plan (D-34): a start date and time, the end by midnight,
 * no overlap with the subscriber's other hourly subscriptions; and how hourly subscriptions
 * sit next to day-based ones (D-06, D-35). Now is 2026-12-09 10:00 in Asia/Jerusalem.
 */
class HourlySubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const D06_ERROR = 'This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).';

    private const MISSING_TIME = 'Choose a start time for an hourly plan.';

    private const ALREADY_OVER = 'This period would already be over. Choose a later start time.';

    private const PAST_MIDNIGHT = 'An hourly subscription must end by midnight of its start day.';

    private const OVERLAP = 'This subscriber already has an hourly subscription at this time.';

    private const ONLY_HOURLY_NOTE = 'This subscriber already has a current subscription, so only hourly plans can be added now.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function hourlyPlan(int $hours = 2, array $attributes = []): Plan
    {
        return Plan::factory()->hourly($hours)->create(array_merge(['price' => '20.00'], $attributes));
    }

    /**
     * A free hourly plan: its subscriptions are paid at once, so nothing is owed between posts.
     */
    private function freeHourlyPlan(int $hours = 2): Plan
    {
        return $this->hourlyPlan($hours, ['price' => '0.00']);
    }

    private function store(Subscriber $subscriber, array $payload, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.subscriptions.create', $subscriber))
            ->post(route('subscribers.subscriptions.store', $subscriber), $payload);
    }

    /**
     * Posts the plan for today at $time.
     */
    private function storeAt(Subscriber $subscriber, Plan $plan, string $time): TestResponse
    {
        return $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09', 'start_time' => $time]);
    }

    /**
     * An hourly subscription of $subscriber today from $from for $hours hours, with nothing owed.
     */
    private function hourlyAt(Subscriber $subscriber, string $from, int $hours, string $state): Subscription
    {
        $startsAt = Carbon::parse('2026-12-09 '.$from);
        $factory = Subscription::factory()->for($subscriber)->hourly();

        return ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create([
            'starts_on' => '2026-12-09',
            'ends_on' => '2026-12-09',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours($hours),
            'duration_hours_snapshot' => $hours,
            'price_snapshot' => '0.00',
        ]);
    }

    private function format(?Carbon $dateTime): ?string
    {
        return $dateTime?->format('Y-m-d H:i');
    }

    // ---------------------------------------------------------------
    // Success and snapshots
    // ---------------------------------------------------------------

    public function test_employee_adds_an_hourly_subscription_and_posted_period_and_snapshots_are_ignored(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $plan = $this->hourlyPlan(3);

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk()
            ->assertSee('data-unit="hours"', false)
            ->assertSeeText($plan->name.' — 20.00 ILS — 3 hours');

        // A later day may start at a clock time already past today.
        $this->store($subscriber, [
            'plan_id' => $plan->id,
            'starts_on' => '2026-12-10',
            'start_time' => '08:00',
            'starts_at' => '2026-12-09 06:00',
            'ends_at' => '2030-01-01 00:00',
            'duration_unit_snapshot' => 'days',
            'duration_hours_snapshot' => 9,
            'price_snapshot' => '1.00',
            'status' => 'active',
        ], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscriber));

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame(PlanDurationUnit::Hours, $subscription->duration_unit_snapshot);
        $this->assertSame(3, $subscription->duration_hours_snapshot);
        $this->assertSame('2026-12-10 08:00', $this->format($subscription->starts_at));
        $this->assertSame('2026-12-10 11:00', $this->format($subscription->ends_at));
        $this->assertSame('2026-12-10', $subscription->starts_on->format('Y-m-d'));
        $this->assertSame('2026-12-10', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame(1, $subscription->duration_days_snapshot);
        $this->assertSame(0, $subscription->max_freeze_days_snapshot);
        $this->assertSame('20.00', $subscription->price_snapshot);
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
        $this->assertSame($employee->id, $subscription->created_by);

        // Shown as date + hours, left-to-right, in the subscriptions table and the payment form.
        $page = $this->actingAs($employee)->get(route('subscribers.show', $subscriber))->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), '<span dir="ltr">2026-12-10 08:00–11:00</span>'));
    }

    public function test_later_plan_changes_leave_an_hourly_subscription_unchanged(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->hourlyPlan(2, ['name' => 'Meeting Room']);

        $this->storeAt($subscriber, $plan, '14:00')->assertSessionHasNoErrors();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('plans.update', $plan), ['name' => 'Meeting Room', 'price' => '99.00', 'duration_unit' => 'hours', 'duration_hours' => 5])
            ->assertSessionHasNoErrors();
        $this->assertSame(5, $plan->fresh()->duration_hours);

        $subscription = Subscription::sole();
        $this->assertSame(2, $subscription->duration_hours_snapshot);
        $this->assertSame('2026-12-09 16:00', $this->format($subscription->ends_at));
        $this->assertSame('20.00', $subscription->price_snapshot);
    }

    public function test_day_plan_ignores_a_posted_start_time(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = Plan::factory()->create(['duration_days' => 30]);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2026-12-09', 'start_time' => '14:00'])
            ->assertSessionHasNoErrors();

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame(PlanDurationUnit::Days, $subscription->duration_unit_snapshot);
        $this->assertNull($subscription->duration_hours_snapshot);
        $this->assertNull($subscription->starts_at);
        $this->assertNull($subscription->ends_at);
        $this->assertSame('2027-01-07', $subscription->ends_on->format('Y-m-d'));
    }

    // ---------------------------------------------------------------
    // Start time
    // ---------------------------------------------------------------

    #[DataProvider('missingTimes')]
    public function test_start_time_is_required_for_an_hourly_plan(array $payload): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->hourlyPlan();

        $this->store($subscriber, array_merge(['plan_id' => $plan->id, 'starts_on' => '2026-12-09'], $payload))
            ->assertRedirect(route('subscribers.subscriptions.create', $subscriber))
            ->assertSessionHasErrors(['start_time' => self::MISSING_TIME]);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function missingTimes(): array
    {
        return [
            'not sent' => [[]],
            'empty' => [['start_time' => '']],
        ];
    }

    #[DataProvider('malformedTimes')]
    public function test_malformed_start_time_is_refused(string $time): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->storeAt($subscriber, $this->hourlyPlan(), $time)->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('subscriptions', 0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedTimes(): array
    {
        return [
            '24:00' => ['24:00'],
            '25:00' => ['25:00'],
            'one-digit hour' => ['9:30'],
            'with seconds' => ['14:00:00'],
            'text' => ['noon'],
        ];
    }

    public function test_start_earlier_today_is_allowed_while_the_period_has_not_ended(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->freeHourlyPlan(2);

        // 08:00–10:00 ends exactly now.
        $this->storeAt($subscriber, $plan, '08:00')->assertSessionHasErrors(['start_time' => self::ALREADY_OVER]);
        $this->assertDatabaseCount('subscriptions', 0);

        // 08:01–10:01 is still running: free, so paid at once and active.
        $this->storeAt($subscriber, $plan, '08:01')->assertSessionHasNoErrors();
        $running = $subscriber->subscriptions()->sole();
        $this->assertSame(SubscriptionStatus::Active, $running->status);
        $this->assertSame('2026-12-09 10:01', $this->format($running->ends_at));
        $this->assertDatabaseCount('payments', 0);

        // Free and starting later: scheduled.
        $this->storeAt($subscriber, $plan, '12:00')->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::Scheduled, $subscriber->subscriptions()->latest('id')->first()->status);
    }

    public function test_period_must_end_by_midnight_of_its_start_day(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->freeHourlyPlan(3);

        $this->storeAt($subscriber, $plan, '21:01')->assertSessionHasErrors(['start_time' => self::PAST_MIDNIGHT]);
        $this->storeAt($subscriber, $plan, '23:59')->assertSessionHasErrors(['start_time' => self::PAST_MIDNIGHT]);
        $this->assertDatabaseCount('subscriptions', 0);

        // Ending exactly at midnight is allowed and stays on its start day.
        $this->storeAt($subscriber, $plan, '21:00')->assertSessionHasNoErrors();

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame('2026-12-10 00:00', $this->format($subscription->ends_at));
        $this->assertSame('2026-12-09', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame('21:00–24:00', $subscription->timeRange());
    }

    public function test_start_time_skipped_by_the_spring_clock_change_is_refused(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = $this->freeHourlyPlan(2);

        // Asia/Jerusalem moves from 02:00 to 03:00 on 2027-03-26.
        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2027-03-26', 'start_time' => '02:30'])
            ->assertSessionHasErrors(['start_time' => "That start time doesn't exist on this day because of the clock change. Choose another time."]);
        $this->assertDatabaseCount('subscriptions', 0);

        $this->store($subscriber, ['plan_id' => $plan->id, 'starts_on' => '2027-03-26', 'start_time' => '03:30'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-03-26 03:30', $this->format($subscriber->subscriptions()->sole()->starts_at));
    }

    #[DataProvider('nonIntegerPlanIds')]
    public function test_plan_id_that_is_not_a_whole_number_is_a_validation_error(string $planId): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->hourlyPlan();

        $this->store($subscriber, ['plan_id' => $planId, 'starts_on' => '2026-12-09', 'start_time' => '14:00'])
            ->assertRedirect(route('subscribers.subscriptions.create', $subscriber))
            ->assertSessionHasErrors('plan_id');

        $this->assertDatabaseCount('subscriptions', 0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonIntegerPlanIds(): array
    {
        return [
            'fraction' => ['1.5'],
            'exponent' => ['1e3'],
            'overflowing number' => ['99999999999999999999'],
        ];
    }

    // ---------------------------------------------------------------
    // No overlap between a subscriber's hourly subscriptions
    // ---------------------------------------------------------------

    public function test_overlapping_period_is_refused_and_adjacent_periods_are_allowed(): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->hourlyAt($subscriber, '14:00', 2, 'scheduled');
        $twoHours = $this->freeHourlyPlan(2);

        foreach (['13:00', '14:00', '15:00'] as $time) {
            $this->storeAt($subscriber, $twoHours, $time)->assertSessionHasErrors(['start_time' => self::OVERLAP]);
        }

        // 13:00–17:00 contains 14:00–16:00.
        $this->storeAt($subscriber, $this->freeHourlyPlan(4), '13:00')->assertSessionHasErrors(['start_time' => self::OVERLAP]);
        $this->assertSame(1, $subscriber->subscriptions()->count());

        // 12:00–14:00 and 16:00–18:00 only touch it.
        $this->storeAt($subscriber, $twoHours, '12:00')->assertSessionHasNoErrors();
        $this->storeAt($subscriber, $twoHours, '16:00')->assertSessionHasNoErrors();
        $this->assertSame(3, $subscriber->subscriptions()->count());
    }

    #[DataProvider('existingStates')]
    public function test_overlap_counts_every_hourly_subscription_that_is_not_cancelled(string $state, bool $blocks): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->hourlyAt($subscriber, '09:00', 2, $state);

        $response = $this->storeAt($subscriber, $this->freeHourlyPlan(2), '10:30');

        if ($blocks) {
            $response->assertSessionHasErrors(['start_time' => self::OVERLAP]);
            $this->assertSame(1, $subscriber->subscriptions()->count());
        } else {
            $response->assertSessionHasNoErrors();
            $this->assertSame(2, $subscriber->subscriptions()->count());
        }
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function existingStates(): array
    {
        return [
            'pending payment' => ['pendingPayment', true],
            'active' => ['active', true],
            'expired' => ['expired', true],
            'cancelled' => ['cancelled', false],
        ];
    }

    public function test_another_subscribers_hourly_subscription_does_not_overlap(): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->hourlyAt(Subscriber::factory()->create(), '14:00', 2, 'scheduled');

        $this->storeAt($subscriber, $this->freeHourlyPlan(2), '14:00')->assertSessionHasNoErrors();

        $this->assertSame(1, $subscriber->subscriptions()->count());
    }

    // ---------------------------------------------------------------
    // Hourly next to day-based subscriptions (D-06, D-35) and money owed (BR-06)
    // ---------------------------------------------------------------

    public function test_current_hourly_subscription_does_not_block_a_day_based_one(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $this->hourlyAt($subscriber, '09:00', 2, 'active');
        $dayPlan = Plan::factory()->create(['name' => 'Monthly Desk']);

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee("\$dispatch('open-subscription-form')", false);

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk()
            ->assertSee('Monthly Desk')
            ->assertDontSee(self::ONLY_HOURLY_NOTE);

        $this->store($subscriber, ['plan_id' => $dayPlan->id, 'starts_on' => '2026-12-09'], $employee)
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $subscriber->subscriptions()->count());
    }

    public function test_current_day_based_subscription_leaves_only_hourly_plans_to_add(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->active()->create(['price_snapshot' => '0.00']);
        $dayPlan = Plan::factory()->create(['name' => 'Monthly Desk']);
        $hourly = $this->hourlyPlan(2, ['name' => 'Meeting Room']);
        Plan::factory()->hourly()->inactive()->create(['name' => 'Old Room']);

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee("\$dispatch('open-subscription-form')", false);

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk()
            ->assertSee(self::ONLY_HOURLY_NOTE)
            ->assertViewHas('plans', fn ($plans): bool => $plans->pluck('id')->all() === [$hourly->id])
            ->assertSee('Meeting Room')
            ->assertDontSee('Monthly Desk')
            ->assertDontSee('Old Room');

        $this->store($subscriber, ['plan_id' => $dayPlan->id, 'starts_on' => '2026-12-20'], $employee)
            ->assertSessionHasErrors(['subscription' => self::D06_ERROR]);
        $this->assertSame(1, $subscriber->subscriptions()->count());

        $this->store($subscriber, ['plan_id' => $hourly->id, 'starts_on' => '2026-12-09', 'start_time' => '14:00'], $employee)
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $subscriber->subscriptions()->where('duration_unit_snapshot', 'hours')->count());
    }

    public function test_without_an_active_hourly_plan_a_current_day_based_subscription_still_blocks(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->active()->create(['price_snapshot' => '0.00']);
        Plan::factory()->hourly()->inactive()->create();

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertDontSee("\$dispatch('open-subscription-form')", false);

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHasErrors(['subscription' => self::D06_ERROR]);
    }

    public function test_money_owed_blocks_an_hourly_subscription_too(): void
    {
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '50.00']);
        $owed = "The subscriber still owes \u{2066}50.00 ".config('app.currency')."\u{2069}. Record the remaining payments before adding a subscription.";

        $this->storeAt($subscriber, $this->hourlyPlan(), '14:00')
            ->assertSessionHasErrors(['subscription' => $owed]);

        $this->assertSame(1, $subscriber->subscriptions()->count());
    }
}
