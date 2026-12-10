<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecordPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function record(Subscription $subscription, array $payload = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.payments.store', $subscription), array_merge([
                'amount' => '50.00',
                'paid_on' => '2026-12-09',
                'method' => 'cash',
                'reference' => '',
                'form_token' => (string) Str::uuid(),
            ], $payload));
    }

    private function bag(Subscription $subscription): string
    {
        return 'payment-'.$subscription->id;
    }

    // ---------------------------------------------------------------
    // Success
    // ---------------------------------------------------------------

    public function test_employee_records_a_partial_payment_and_the_status_stays_pending(): void
    {
        $employee = User::factory()->employee()->create();
        $admin = User::factory()->admin()->create();
        $subscription = Subscription::factory()->create(['price_snapshot' => '50.00', 'created_at' => Carbon::create(2026, 12, 1, 9, 0, 0)]);

        $this->record($subscription, [
            'amount' => '20.50',
            'paid_on' => '2026-12-08',
            'method' => 'bank_transfer',
            'reference' => 'TRX-1',
            'recorded_by' => $admin->id,
            'status' => 'voided',
            'subscription_id' => 999,
        ], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success', 'Payment Recorded Successfully');

        $payment = Payment::sole();
        $this->assertSame($subscription->id, $payment->subscription_id);
        $this->assertSame('20.50', $payment->amount);
        $this->assertSame('2026-12-08', $payment->paid_on->format('Y-m-d'));
        $this->assertSame(PaymentMethod::BankTransfer, $payment->method);
        $this->assertSame('TRX-1', $payment->reference);
        $this->assertSame(PaymentStatus::Confirmed, $payment->status);
        $this->assertSame($employee->id, $payment->recorded_by);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
        $this->assertSame('29.50', $subscription->remainingAmount());
    }

    public function test_full_payment_activates_a_pending_subscription_that_already_started(): void
    {
        $subscription = Subscription::factory()->create(['price_snapshot' => '50.00', 'starts_on' => today()]);
        Payment::factory()->for($subscription)->create(['amount' => '20.00']);

        $this->record($subscription, ['amount' => '30.00'], User::factory()->admin()->create())
            ->assertSessionHasNoErrors();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('0.00', $subscription->remainingAmount());
    }

    public function test_full_payment_schedules_a_pending_subscription_that_starts_later(): void
    {
        $subscription = Subscription::factory()->create([
            'price_snapshot' => '50.00',
            'starts_on' => today()->addDays(5),
            'ends_on' => today()->addDays(34),
        ]);

        $this->record($subscription)->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::Scheduled, $subscription->fresh()->status);
    }

    #[DataProvider('statusesThatStay')]
    public function test_full_payment_on_a_subscription_that_is_not_pending_keeps_its_status(string $state, SubscriptionStatus $status): void
    {
        $subscription = Subscription::factory()->{$state}()->create(['price_snapshot' => '50.00']);

        $this->record($subscription)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Payment Recorded Successfully');

        $subscription->refresh();
        $this->assertSame($status, $subscription->status);
        $this->assertSame('0.00', $subscription->remainingAmount());
    }

    /**
     * @return array<string, array{string, SubscriptionStatus}>
     */
    public static function statusesThatStay(): array
    {
        return [
            'scheduled' => ['scheduled', SubscriptionStatus::Scheduled],
            'active' => ['active', SubscriptionStatus::Active],
            'frozen' => ['frozen', SubscriptionStatus::Frozen],
            'expired' => ['expired', SubscriptionStatus::Expired],
        ];
    }

    #[DataProvider('hourlyPeriods')]
    public function test_full_payment_of_an_hourly_subscription_sets_its_status_by_the_time_and_keeps_its_period(string $from, string $to, SubscriptionStatus $status): void
    {
        $subscription = Subscription::factory()->hourly()->create([
            'price_snapshot' => '50.00',
            'starts_at' => Carbon::parse('2026-12-09 '.$from),
            'ends_at' => Carbon::parse('2026-12-09 '.$to),
        ]);

        $this->record($subscription)->assertSessionHasNoErrors();

        $subscription->refresh();
        $this->assertSame($status, $subscription->status);
        $this->assertSame('2026-12-09 '.$from, $subscription->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09 '.$to, $subscription->ends_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09', $subscription->starts_on->format('Y-m-d'));
    }

    /**
     * Now is 10:00.
     *
     * @return array<string, array{string, string, SubscriptionStatus}>
     */
    public static function hourlyPeriods(): array
    {
        return [
            'paid before its start' => ['14:00', '16:00', SubscriptionStatus::Scheduled],
            'paid at its start' => ['10:00', '12:00', SubscriptionStatus::Active],
            'paid while it runs' => ['09:00', '11:00', SubscriptionStatus::Active],
            'paid at its end' => ['08:00', '10:00', SubscriptionStatus::Expired],
            'paid after its end' => ['07:00', '09:00', SubscriptionStatus::Expired],
        ];
    }

    // ---------------------------------------------------------------
    // Refusals by the service
    // ---------------------------------------------------------------

    public function test_cancelled_subscription_is_refused(): void
    {
        $subscription = Subscription::factory()->cancelled()->create();

        $this->record($subscription)
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrors(['payment' => "Payments can't be recorded on a cancelled subscription."], null, $this->bag($subscription));

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
    }

    public function test_fully_paid_subscription_is_refused(): void
    {
        $subscription = Subscription::factory()->active()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($subscription)->create(['amount' => '50.00']);

        $this->record($subscription, ['amount' => '1.00'])
            ->assertSessionHasErrors(['amount' => 'This subscription is already fully paid.'], null, $this->bag($subscription));

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_amount_over_the_remaining_balance_is_refused(): void
    {
        $subscription = Subscription::factory()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($subscription)->create(['amount' => '20.00']);

        $this->record($subscription, ['amount' => '30.01'])
            ->assertSessionHasErrors(['amount' => 'The amount is more than the remaining balance.'], null, $this->bag($subscription));

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->fresh()->status);
    }

    public function test_payment_date_before_the_day_the_subscription_was_added_is_refused(): void
    {
        $subscription = Subscription::factory()->create(['price_snapshot' => '50.00', 'created_at' => Carbon::create(2026, 12, 5, 14, 30, 0)]);

        $this->record($subscription, ['amount' => '10.00', 'paid_on' => '2026-12-04'])
            ->assertSessionHasErrors(['paid_on' => "The payment date can't be before the subscription was added."], null, $this->bag($subscription));

        $this->assertDatabaseCount('payments', 0);

        // The day it was added counts, even though it was added later that day.
        $this->record($subscription, ['amount' => '10.00', 'paid_on' => '2026-12-05'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('payments', 1);

        $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertOk()
            ->assertSee('min="2026-12-05"', false);
    }

    public function test_refusal_for_a_form_no_longer_drawn_is_still_shown_on_the_page(): void
    {
        $subscription = Subscription::factory()->create(['price_snapshot' => '50.00']);

        // Two staff members had the form open; the first one paid in full.
        $this->record($subscription)->assertSessionHasNoErrors();

        $this->actingAs(User::factory()->employee()->create())
            ->followingRedirects()
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.payments.store', $subscription), [
                'amount' => '50.00',
                'paid_on' => '2026-12-09',
                'method' => 'cash',
                'form_token' => (string) Str::uuid(),
            ])
            ->assertOk()
            ->assertViewIs('subscribers.show')
            ->assertSee('This subscription is already fully paid.')
            ->assertDontSee(route('subscriptions.payments.store', $subscription));

        $this->assertDatabaseCount('payments', 1);
    }

    // ---------------------------------------------------------------
    // Request validation
    // ---------------------------------------------------------------

    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_refused_in_the_form_error_bag(array $payload, string $errorField): void
    {
        $subscription = Subscription::factory()->create(['price_snapshot' => '50.00']);

        $this->record($subscription, $payload)
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrors($errorField, null, $this->bag($subscription))
            ->assertSessionDoesntHaveErrors($errorField);

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->fresh()->status);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'zero amount' => [['amount' => '0'], 'amount'],
            'negative amount' => [['amount' => '-5'], 'amount'],
            'leading plus' => [['amount' => '+5'], 'amount'],
            'leading dot' => [['amount' => '.5'], 'amount'],
            'three decimals' => [['amount' => '1.234'], 'amount'],
            'exponent' => [['amount' => '1e1'], 'amount'],
            'missing amount' => [['amount' => ''], 'amount'],
            'future date' => [['paid_on' => '2026-12-10'], 'paid_on'],
            'date in another format' => [['paid_on' => '09/12/2026'], 'paid_on'],
            'unknown method' => [['method' => 'cheque'], 'method'],
            'reference too long' => [['reference' => str_repeat('a', 101)], 'reference'],
            'missing form token' => [['form_token' => ''], 'form_token'],
            'form token not a uuid' => [['form_token' => 'abc'], 'form_token'],
        ];
    }

    public function test_reference_of_one_hundred_characters_is_accepted(): void
    {
        $subscription = Subscription::factory()->create();

        $this->record($subscription, ['reference' => str_repeat('a', 100)])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('payments', 1);
    }

    // ---------------------------------------------------------------
    // One-time form token (AC-7)
    // ---------------------------------------------------------------

    public function test_resubmitting_the_same_form_records_only_one_payment(): void
    {
        $user = User::factory()->employee()->create();
        $subscription = Subscription::factory()->create(['price_snapshot' => '50.00']);
        $token = (string) Str::uuid();

        $this->record($subscription, ['form_token' => $token], $user)
            ->assertSessionHas('success', 'Payment Recorded Successfully');

        // The subscription is now fully paid, but the resubmit is recognised by its token first.
        $this->record($subscription, ['form_token' => $token], $user)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success', 'Payment Already Recorded');

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_form_token_used_on_another_subscription_is_refused(): void
    {
        $first = Subscription::factory()->create(['price_snapshot' => '50.00']);
        $second = Subscription::factory()->create(['price_snapshot' => '50.00']);
        $token = (string) Str::uuid();

        $this->record($first, ['amount' => '10.00', 'form_token' => $token])->assertSessionHasNoErrors();

        $this->record($second, ['amount' => '10.00', 'form_token' => $token])
            ->assertSessionHasErrors(['payment' => 'This form was already used.'], null, $this->bag($second));

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('50.00', $second->fresh()->remainingAmount());
    }

    // ---------------------------------------------------------------
    // Guests
    // ---------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $subscription = Subscription::factory()->create();

        $this->post(route('subscriptions.payments.store', $subscription), [
            'amount' => '10.00',
            'paid_on' => '2026-12-09',
            'method' => 'cash',
            'form_token' => (string) Str::uuid(),
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('payments', 0);
    }
}
