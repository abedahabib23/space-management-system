<?php

namespace Tests\Feature\Acceptance;

use App\Enums\FreezeStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SM-602: one end-to-end journey per acceptance criterion of SRS §7 (AC-1 … AC-15),
 * through the HTTP routes as a staff member uses them. The edge cases live in the
 * feature tests of each module; these tests prove the criteria hold together.
 */
class AcceptanceCriteriaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function employee(): User
    {
        return User::factory()->employee()->create();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function plan(string $price = '100.00', int $days = 30, int $maxFreezeDays = 7): Plan
    {
        return Plan::factory()->create([
            'price' => $price,
            'duration_days' => $days,
            'max_freeze_days' => $maxFreezeDays,
        ]);
    }

    private function addSubscription(User $user, Subscriber $subscriber, Plan $plan, string $startsOn = '2026-12-09'): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('subscribers.show', $subscriber))
            ->post(route('subscribers.subscriptions.store', $subscriber), [
                'plan_id' => $plan->id,
                'starts_on' => $startsOn,
            ]);
    }

    private function pay(User $user, Subscription $subscription, string $amount, ?string $token = null, string $method = 'cash'): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.payments.store', $subscription), [
                'amount' => $amount,
                'paid_on' => today()->format('Y-m-d'),
                'method' => $method,
                'reference' => '',
                'form_token' => $token ?? (string) Str::uuid(),
            ]);
    }

    private function void(User $user, Payment $payment, string $reason = 'Entered by mistake.'): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('subscribers.show', $payment->subscription->subscriber_id))
            ->patch(route('payments.void', $payment), ['void_reason' => $reason]);
    }

    private function freeze(User $user, Subscription $subscription, string $startsOn, string $endsOn): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.freezes.store', $subscription), [
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'reason' => 'Travelling',
            ]);
    }

    private function renew(User $user, Subscription $subscription): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.renew', $subscription));
    }

    private function money(string $amount): string
    {
        return $amount.' '.config('app.currency');
    }

    // ---------------------------------------------------------------
    // AC-1 … AC-14
    // ---------------------------------------------------------------

    /**
     * AC-1 (FR-01, FR-03): an Employee adds a subscriber and creates a subscription for them.
     */
    public function test_ac_01_employee_adds_a_subscriber_and_creates_a_subscription_for_them(): void
    {
        $employee = $this->employee();
        $plan = $this->plan('120.00', 30);

        $this->actingAs($employee)->get(route('subscribers.create'))->assertOk();
        $this->actingAs($employee)
            ->post(route('subscribers.store'), [
                'full_name' => 'Lina Haddad',
                'phone' => '0791234567',
                'email' => 'lina@example.com',
                'notes' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.index'));

        $subscriber = Subscriber::where('phone', '0791234567')->sole();
        $this->assertSame('Lina Haddad', $subscriber->full_name);

        $this->actingAs($employee)->get(route('subscribers.subscriptions.create', $subscriber))->assertOk();
        $this->addSubscription($employee, $subscriber, $plan)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscriber));

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('120.00', $subscription->price_snapshot);
        $this->assertSame('2026-12-09', $subscription->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-07', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame($employee->id, $subscription->created_by);

        $this->actingAs($employee)->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee('Lina Haddad')
            ->assertSee($plan->name);
    }

    /**
     * AC-2 (FR-01): a subscriber with a phone number already in use is refused.
     */
    public function test_ac_02_subscriber_with_a_duplicate_phone_is_refused(): void
    {
        $employee = $this->employee();
        Subscriber::factory()->create(['phone' => '0791234567']);

        $this->actingAs($employee)
            ->from(route('subscribers.create'))
            ->post(route('subscribers.store'), [
                'full_name' => 'Someone Else',
                'phone' => '079 123 4567', // the same number, typed with spaces
            ])
            ->assertRedirect(route('subscribers.create'))
            ->assertSessionHasErrors('phone');

        $this->assertSame(1, Subscriber::count());
        $this->assertDatabaseMissing('subscribers', ['full_name' => 'Someone Else']);
    }

    /**
     * AC-3 (BR-02): changing a plan's price doesn't change an existing subscription.
     */
    public function test_ac_03_changing_the_plan_price_does_not_change_an_existing_subscription(): void
    {
        $employee = $this->employee();
        $admin = $this->admin();
        $plan = $this->plan('100.00', 30, 7);
        $subscriber = Subscriber::factory()->create();

        $this->addSubscription($employee, $subscriber, $plan)->assertSessionHasNoErrors();
        $subscription = $subscriber->subscriptions()->sole();

        $this->actingAs($admin)
            ->put(route('plans.update', $plan), [
                'name' => $plan->name,
                'price' => '150.00',
                'duration_days' => 60,
                'max_freeze_days' => 14,
                'features' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $this->assertSame('150.00', $plan->fresh()->price);

        $subscription->refresh();
        $this->assertSame('100.00', $subscription->price_snapshot);
        $this->assertSame(30, $subscription->duration_days_snapshot);
        $this->assertSame(7, $subscription->max_freeze_days_snapshot);
        $this->assertSame('2027-01-07', $subscription->ends_on->format('Y-m-d'));

        $this->actingAs($employee)->get(route('subscribers.show', $subscriber))
            ->assertViewHas('totalRemaining', '100.00');

        // A new subscription takes the new price.
        $other = Subscriber::factory()->create();
        $this->addSubscription($employee, $other, $plan)->assertSessionHasNoErrors();
        $this->assertSame('150.00', $other->subscriptions()->sole()->price_snapshot);
    }

    /**
     * AC-4 (BR-01): a second current subscription for the same subscriber is refused.
     */
    public function test_ac_04_second_current_subscription_for_the_same_subscriber_is_refused(): void
    {
        $employee = $this->employee();
        $plan = $this->plan();
        $subscriber = Subscriber::factory()->create();
        $current = Subscription::factory()->for($subscriber)->active()->create();
        Payment::factory()->for($current)->create(['amount' => $current->price_snapshot]);

        $this->actingAs($employee)
            ->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHasErrors('subscription');

        $this->addSubscription($employee, $subscriber, $plan, '2027-02-01')
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHasErrors('subscription');

        $this->assertSame(1, $subscriber->subscriptions()->count());
    }

    /**
     * AC-5 (FR-04, BR-04): a full payment activates the subscription; a partial one doesn't.
     */
    public function test_ac_05_full_payment_activates_the_subscription_and_a_partial_one_does_not(): void
    {
        $employee = $this->employee();
        $subscriber = Subscriber::factory()->create();
        $this->addSubscription($employee, $subscriber, $this->plan('100.00'))->assertSessionHasNoErrors();
        $subscription = $subscriber->subscriptions()->sole();

        $this->pay($employee, $subscription, '40.00')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Payment Recorded Successfully');
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->fresh()->status);

        $this->pay($employee, $subscription, '60.00', method: 'card')->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
        $this->assertSame(2, $subscription->payments()->count());
    }

    /**
     * AC-6 (FR-04): the remaining amount is exact after partial payments and a void.
     */
    public function test_ac_06_remaining_amount_is_exact_after_partial_payments_and_a_void(): void
    {
        $employee = $this->employee();
        $subscriber = Subscriber::factory()->create();
        $this->addSubscription($employee, $subscriber, $this->plan('100.00'))->assertSessionHasNoErrors();
        $subscription = $subscriber->subscriptions()->sole();

        $this->pay($employee, $subscription, '0.10')->assertSessionHasNoErrors();
        $this->pay($employee, $subscription, '0.20')->assertSessionHasNoErrors();
        $this->pay($employee, $subscription, '33.33')->assertSessionHasNoErrors();

        $this->actingAs($employee)->get(route('subscribers.show', $subscriber))
            ->assertViewHas('totalRemaining', '66.37')
            ->assertSee($this->money('66.37'));

        $this->void($this->admin(), Payment::where('amount', '33.33')->sole())->assertSessionHasNoErrors();

        $this->actingAs($employee)->get(route('subscribers.show', $subscriber))
            ->assertViewHas('totalRemaining', '99.70')
            ->assertSee($this->money('99.70'));
        $this->assertSame('99.70', $subscription->fresh()->remainingAmount());
    }

    /**
     * AC-7 (FR-04): submitting the payment form again doesn't create a second payment.
     */
    public function test_ac_07_resubmitting_the_payment_form_does_not_create_a_second_payment(): void
    {
        $employee = $this->employee();
        $subscription = Subscription::factory()->create(['price_snapshot' => '100.00']);
        $token = (string) Str::uuid();

        $this->pay($employee, $subscription, '30.00', $token)
            ->assertSessionHas('success', 'Payment Recorded Successfully');
        $this->pay($employee, $subscription, '30.00', $token)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success', 'Payment Already Recorded');

        $this->assertSame(1, Payment::count());
        $this->assertSame('70.00', $subscription->fresh()->remainingAmount());
    }

    /**
     * AC-8 (BR-05): an Employee can't void a payment; a voided payment stays in the history.
     */
    public function test_ac_08_employee_cannot_void_a_payment_and_a_voided_payment_stays_in_the_history(): void
    {
        $employee = $this->employee();
        $admin = User::factory()->admin()->create(['name' => 'Omar Admin']);
        $subscription = Subscription::factory()->active()->create(['price_snapshot' => '80.00']);
        $this->pay($employee, $subscription, '80.00')->assertSessionHasNoErrors();
        $payment = Payment::sole();

        $this->void($employee, $payment)->assertForbidden();
        $this->assertSame(PaymentStatus::Confirmed, $payment->fresh()->status);

        $this->void($admin, $payment, 'Paid twice by mistake.')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id));

        $payment->refresh();
        $this->assertSame(PaymentStatus::Voided, $payment->status);
        $this->assertSame($admin->id, $payment->voided_by);
        $this->assertSame('80.00', $payment->amount);
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status); // D-17

        $this->actingAs($employee)->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertViewHas('payments', fn ($payments): bool => $payments->count() === 1 && $payments->first()->is($payment))
            ->assertSee('Voided')
            ->assertSee('Paid twice by mistake.')
            ->assertSee('Omar Admin')
            ->assertViewHas('totalRemaining', '80.00');
    }

    /**
     * AC-9 (FR-03): a subscription expires automatically after its end date (daily command).
     */
    public function test_ac_09_subscription_expires_automatically_after_its_end_date(): void
    {
        $subscription = Subscription::factory()->active()->create([
            'starts_on' => Carbon::create(2026, 11, 10),
            'ends_on' => Carbon::create(2026, 12, 9),
        ]);

        // On its last day it is still active.
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);

        // The scheduled run after midnight (Asia/Jerusalem) expires it.
        $this->travelTo(Carbon::create(2026, 12, 10, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);

        $this->actingAs($this->employee())
            ->get(route('subscriptions.index', ['view' => 'expired']))
            ->assertOk()
            ->assertSee($subscription->subscriber->full_name);
    }

    /**
     * AC-10 (FR-05): an Employee freezes an active subscription within the rules; otherwise it is refused.
     */
    public function test_ac_10_employee_freezes_an_active_subscription_within_the_rules_and_is_refused_otherwise(): void
    {
        $employee = $this->employee();
        $active = Subscription::factory()->active()->create(['max_freeze_days_snapshot' => 7]);

        // Longer than the plan allows.
        $this->freeze($employee, $active, '2026-12-09', '2026-12-16')
            ->assertSessionHasErrorsIn('freeze-'.$active->id, 'ends_on');

        // Not active.
        $pending = Subscription::factory()->create(['max_freeze_days_snapshot' => 7]);
        $this->freeze($employee, $pending, '2026-12-09', '2026-12-11')
            ->assertSessionHasErrorsIn('freeze-'.$pending->id, 'freeze');

        $this->assertSame(0, SubscriptionFreeze::count());

        // Within the rules: 3 of 7 days, starting today.
        $this->freeze($employee, $active, '2026-12-09', '2026-12-11')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Subscription Frozen Successfully');

        $freeze = SubscriptionFreeze::sole();
        $this->assertSame($active->id, $freeze->subscription_id);
        $this->assertSame(FreezeStatus::Running, $freeze->status);
        $this->assertSame($employee->id, $freeze->performed_by);
        $this->assertSame(SubscriptionStatus::Frozen, $active->fresh()->status);
        $this->assertSame(SubscriptionStatus::PendingPayment, $pending->fresh()->status);
    }

    /**
     * AC-11 (FR-05): after a freeze ends the subscription is active again with a later end date.
     */
    public function test_ac_11_after_a_freeze_ends_the_subscription_is_active_with_an_extended_end_date(): void
    {
        $employee = $this->employee();
        $subscription = Subscription::factory()->active()->create([
            'starts_on' => Carbon::create(2026, 12, 1),
            'ends_on' => Carbon::create(2026, 12, 30),
            'max_freeze_days_snapshot' => 7,
        ]);

        $this->freeze($employee, $subscription, '2026-12-09', '2026-12-11')->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::Frozen, $subscription->fresh()->status);

        // Still frozen on its last day.
        $this->travelTo(Carbon::create(2026, 12, 11, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Frozen, $subscription->fresh()->status);

        // The day after, the daily command ends it and adds the 3 days.
        $this->travelTo(Carbon::create(2026, 12, 12, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('2027-01-02', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame(FreezeStatus::Ended, SubscriptionFreeze::sole()->status);
        $this->assertSame(3, SubscriptionFreeze::sole()->days);
    }

    /**
     * AC-12 (FR-06, BR-06): renewal is refused while money is owed and allowed once it is paid.
     */
    public function test_ac_12_renewal_is_refused_while_money_is_owed_and_allowed_after_paying_it(): void
    {
        $employee = $this->employee();
        $subscription = Subscription::factory()->active()->create([
            'plan_id' => $this->plan('100.00')->id,
            'price_snapshot' => '100.00',
            'starts_on' => Carbon::create(2026, 11, 13),
            'ends_on' => Carbon::create(2026, 12, 12),
        ]);
        $this->pay($employee, $subscription, '60.00')->assertSessionHasNoErrors();
        $this->pay($employee, $subscription, '40.00')->assertSessionHasNoErrors();

        // A wrong payment is voided: 40.00 is owed again.
        $this->void($this->admin(), Payment::where('amount', '40.00')->sole())->assertSessionHasNoErrors();

        $this->renew($employee, $subscription)
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrorsIn('renew-'.$subscription->id, 'renewal');
        $this->assertSame(1, Subscription::count());

        $this->pay($employee, $subscription, '40.00')->assertSessionHasNoErrors();

        $this->renew($employee, $subscription)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Subscription Renewed Successfully');
        $this->assertSame(2, Subscription::count());
        $this->assertSame($subscription->id, Subscription::latest('id')->first()->previous_subscription_id);
    }

    /**
     * AC-13 (FR-06): paying the renewal creates a new period that starts after the current one; the old one is kept.
     */
    public function test_ac_13_paid_renewal_starts_after_the_current_period_and_keeps_the_old_one(): void
    {
        $employee = $this->employee();
        $plan = $this->plan('120.00', 30);
        $current = Subscription::factory()->active()->create([
            'plan_id' => $plan->id,
            'price_snapshot' => '100.00',
            'starts_on' => Carbon::create(2026, 11, 13),
            'ends_on' => Carbon::create(2026, 12, 12),
        ]);
        $this->pay($employee, $current, '100.00')->assertSessionHasNoErrors();

        $this->renew($employee, $current)->assertSessionHasNoErrors();
        $renewal = Subscription::whereKeyNot($current->id)->sole();

        $this->assertSame($current->id, $renewal->previous_subscription_id);
        $this->assertSame(SubscriptionStatus::PendingPayment, $renewal->status);
        $this->assertSame('120.00', $renewal->price_snapshot); // the plan's current terms
        $this->assertSame('2026-12-13', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-11', $renewal->ends_on->format('Y-m-d'));

        $this->pay($employee, $renewal, '120.00')->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::Scheduled, $renewal->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $current->fresh()->status);

        // The day after the current period ends, the new one takes over.
        $this->travelTo(Carbon::create(2026, 12, 13, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();

        $current->refresh();
        $this->assertSame(SubscriptionStatus::Expired, $current->status);
        $this->assertSame('2026-12-12', $current->ends_on->format('Y-m-d'));
        $this->assertSame('100.00', $current->price_snapshot);
        $this->assertSame(1, $current->payments()->count());
        $this->assertSame(SubscriptionStatus::Active, $renewal->fresh()->status);

        $this->actingAs($employee)->get(route('subscribers.show', $current->subscriber_id))
            ->assertOk()
            ->assertSee('2026-11-13')
            ->assertSee('2027-01-11');
    }

    /**
     * AC-14 (FR-07): the dashboard shows the correct numbers.
     */
    public function test_ac_14_dashboard_shows_the_correct_numbers(): void
    {
        $admin = $this->admin();
        $employee = $this->employee();

        $pending = Subscription::factory()->create(['price_snapshot' => '50.00']);
        $nearExpiry = Subscription::factory()->active()->create(['price_snapshot' => '30.00', 'ends_on' => today()->addDays(5)]);
        Subscription::factory()->active()->create(['price_snapshot' => '0.00', 'ends_on' => today()->addDays(25)]);
        Subscription::factory()->frozen()->create(['price_snapshot' => '0.00']);
        Subscription::factory()->expired()->create(['price_snapshot' => '0.00']);
        Subscription::factory()->cancelled()->create(['price_snapshot' => '99.00']);
        Subscriber::factory()->inactive()->create();

        // Staff record payments as they would at the desk.
        $this->pay($employee, $pending, '20.00', method: 'bank_transfer')->assertSessionHasNoErrors();
        $this->pay($employee, $nearExpiry, '30.00')->assertSessionHasNoErrors();
        $this->pay($employee, $pending, '5.00')->assertSessionHasNoErrors();
        $this->void($admin, Payment::where('amount', '5.00')->sole())->assertSessionHasNoErrors();

        $counts = [
            'subscribers' => 7,
            'pending_payment' => 1,
            'active' => 2,
            'frozen' => 1,
            'expired' => 1,
            'near_expiry' => 1,
        ];

        $this->actingAs($employee)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('counts', $counts)
            ->assertViewHas('totals', null);

        $response = $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('counts', $counts);
        $totals = $response->viewData('totals');

        $this->assertSame('2026-12-01', $totals['from']->format('Y-m-d'));
        $this->assertSame('2026-12-09', $totals['to']->format('Y-m-d'));
        $this->assertSame('50.00', $totals['total']);
        $this->assertSame(2, $totals['count']);
        $this->assertSame([
            ['method' => PaymentMethod::Cash, 'total' => '30.00', 'count' => 1],
            ['method' => PaymentMethod::BankTransfer, 'total' => '20.00', 'count' => 1],
            ['method' => PaymentMethod::Card, 'total' => '0.00', 'count' => 0],
        ], $totals['methods']);
        $this->assertSame('30.00', $totals['owed']); // 50.00 − 20.00; the cancelled 99.00 is left out

        $response->assertSee($this->money('50.00'))->assertSee($this->money('30.00'));
    }

    // ---------------------------------------------------------------
    // AC-15: Employees can't perform Admin actions
    // ---------------------------------------------------------------

    /**
     * Every route behind an Admin-only Gate, with whether a successful call writes.
     *
     * @return array<string, array{string, bool}>
     */
    public static function adminOnlyRoutes(): array
    {
        return [
            'staff.index' => ['staff.index', false],
            'staff.create' => ['staff.create', false],
            'staff.store' => ['staff.store', true],
            'staff.deactivate' => ['staff.deactivate', true],
            'staff.activate' => ['staff.activate', true],
            'staff.destroy' => ['staff.destroy', true],
            'staff.restore' => ['staff.restore', true],
            'plans.create' => ['plans.create', false],
            'plans.store' => ['plans.store', true],
            'plans.edit' => ['plans.edit', false],
            'plans.update' => ['plans.update', true],
            'plans.activate' => ['plans.activate', true],
            'plans.deactivate' => ['plans.deactivate', true],
            'plans.destroy' => ['plans.destroy', true],
            'plans.restore' => ['plans.restore', true],
            'subscribers.activate' => ['subscribers.activate', true],
            'subscribers.deactivate' => ['subscribers.deactivate', true],
            'subscribers.destroy' => ['subscribers.destroy', true],
            'subscribers.restore' => ['subscribers.restore', true],
            'subscriptions.cancel' => ['subscriptions.cancel', true],
            'payments.void' => ['payments.void', true],
        ];
    }

    /**
     * Builds the records the route acts on and sends the request as $user.
     */
    private function callAdminRoute(string $name, User $user, array $fixtures): TestResponse
    {
        $this->actingAs($user);

        return match ($name) {
            'staff.index' => $this->get(route('staff.index')),
            'staff.create' => $this->get(route('staff.create')),
            'staff.store' => $this->post(route('staff.store'), [
                'name' => 'New Employee',
                'email' => 'new.employee@example.com',
                'password' => 'Str0ng-Passw0rd!',
                'password_confirmation' => 'Str0ng-Passw0rd!',
            ]),
            'staff.deactivate' => $this->patch(route('staff.deactivate', $fixtures['otherEmployee'])),
            'staff.activate' => $this->patch(route('staff.activate', $fixtures['inactiveEmployee'])),
            'staff.destroy' => $this->delete(route('staff.destroy', $fixtures['otherEmployee'])),
            'staff.restore' => $this->patch(route('staff.restore', $fixtures['deletedEmployee'])),
            'plans.create' => $this->get(route('plans.create')),
            'plans.store' => $this->post(route('plans.store'), [
                'name' => 'Brand New Plan',
                'price' => '45.00',
                'duration_days' => 30,
                'max_freeze_days' => 5,
            ]),
            'plans.edit' => $this->get(route('plans.edit', $fixtures['activePlan'])),
            'plans.update' => $this->put(route('plans.update', $fixtures['activePlan']), [
                'name' => 'Renamed Plan',
                'price' => '999.00',
                'duration_days' => 30,
                'max_freeze_days' => 5,
            ]),
            'plans.activate' => $this->patch(route('plans.activate', $fixtures['inactivePlan'])),
            'plans.deactivate' => $this->patch(route('plans.deactivate', $fixtures['activePlan'])),
            'plans.destroy' => $this->delete(route('plans.destroy', $fixtures['activePlan'])),
            'plans.restore' => $this->patch(route('plans.restore', $fixtures['deletedPlan'])),
            'subscribers.activate' => $this->patch(route('subscribers.activate', $fixtures['inactiveSubscriber'])),
            'subscribers.deactivate' => $this->patch(route('subscribers.deactivate', $fixtures['activeSubscriber'])),
            'subscribers.destroy' => $this->delete(route('subscribers.destroy', $fixtures['activeSubscriber'])),
            'subscribers.restore' => $this->patch(route('subscribers.restore', $fixtures['deletedSubscriber'])),
            'subscriptions.cancel' => $this->patch(route('subscriptions.cancel', $fixtures['subscription'])),
            'payments.void' => $this->patch(route('payments.void', $fixtures['payment']), ['void_reason' => 'Not allowed.']),
        };
    }

    /**
     * Every row of the tables an Admin action can change.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshot(): array
    {
        return collect(['users', 'plans', 'subscribers', 'subscriptions', 'subscription_freezes', 'payments'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all()])
            ->all();
    }

    /**
     * AC-15 (§2.4): an Employee can't perform any Admin action; the same request by an Admin works.
     */
    #[DataProvider('adminOnlyRoutes')]
    public function test_ac_15_employee_cannot_perform_admin_actions(string $routeName, bool $writes): void
    {
        $employee = $this->employee();
        $admin = $this->admin();
        $fixtures = [
            'otherEmployee' => $this->employee(),
            'inactiveEmployee' => User::factory()->employee()->inactive()->create(),
            'deletedEmployee' => User::factory()->employee()->trashed()->create(),
            'activePlan' => $this->plan(),
            'inactivePlan' => Plan::factory()->inactive()->create(),
            'deletedPlan' => Plan::factory()->trashed()->create(),
            'activeSubscriber' => Subscriber::factory()->create(),
            'inactiveSubscriber' => Subscriber::factory()->inactive()->create(),
            'deletedSubscriber' => Subscriber::factory()->trashed()->create(),
            'subscription' => Subscription::factory()->active()->create(),
            'payment' => Payment::factory()->create(),
        ];

        $before = $this->snapshot();

        $this->callAdminRoute($routeName, $employee, $fixtures)->assertForbidden();
        $this->assertSame($before, $this->snapshot(), "{$routeName}: an Employee's request must change nothing.");

        $response = $this->callAdminRoute($routeName, $admin, $fixtures);
        $this->assertContains($response->getStatusCode(), [200, 302], "{$routeName}: the Admin's request should succeed.");
        $response->assertSessionHasNoErrors();

        if ($writes) {
            $this->assertNotSame($before, $this->snapshot(), "{$routeName}: the Admin's request should change the data.");
        }
    }

    /**
     * AC-15 (§2.4, D-31): the payment totals on the dashboard are Admin-only.
     */
    public function test_ac_15_employee_cannot_see_the_dashboard_payment_totals(): void
    {
        $subscription = Subscription::factory()->create(['price_snapshot' => '250.00']);
        Payment::factory()->for($subscription)->create(['amount' => '123.45']);

        $this->actingAs($this->employee())
            ->get(route('dashboard', ['from' => '2026-01-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertViewHas('totals', null)
            ->assertDontSee('Total received')
            ->assertDontSee($this->money('123.45'))
            ->assertDontSee($this->money('126.55'));

        $this->actingAs($this->admin())
            ->get(route('dashboard', ['from' => '2026-01-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Total received')
            ->assertSee($this->money('123.45'))
            ->assertSee($this->money('126.55'));
    }

    /**
     * AC-15 guard: the list above covers every route behind a Gate, so a new Admin route
     * can't be added without this test checking it.
     */
    public function test_ac_15_list_covers_every_gated_route(): void
    {
        $gated = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => collect($route->gatherMiddleware())->contains(fn ($middleware): bool => is_string($middleware) && str_starts_with($middleware, 'can:')))
            ->map(fn (RoutingRoute $route): ?string => $route->getName())
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing(array_keys(self::adminOnlyRoutes()), $gated);
    }
}
