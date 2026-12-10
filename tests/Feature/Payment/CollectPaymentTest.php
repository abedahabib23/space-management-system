<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Collect payment (D-41): one payment over the subscriber's whole balance, split oldest first.
 */
class CollectPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const BAG = 'collect-payment';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function collect(Subscriber $subscriber, array $payload = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.show', $subscriber))
            ->post(route('subscribers.payments.collect', $subscriber), array_merge([
                'amount' => '10.00',
                'paid_on' => '2026-12-09',
                'method' => 'cash',
                'reference' => '',
                'form_token' => (string) Str::uuid(),
            ], $payload));
    }

    /**
     * A subscription of $subscriber with $price owed minus $paid already paid.
     */
    private function owing(Subscriber $subscriber, string $price, string $paid = '0.00', array $attributes = [], ?string $state = 'expired'): Subscription
    {
        $factory = Subscription::factory()->for($subscriber);
        $factory = $state === null ? $factory : $factory->{$state}();

        $subscription = $factory->create(array_merge([
            'price_snapshot' => $price,
            'created_at' => Carbon::create(2026, 11, 1, 9, 0, 0),
        ], $attributes));

        if (bccomp($paid, '0', 2) > 0) {
            Payment::factory()->for($subscription)->create(['amount' => $paid, 'paid_on' => '2026-11-01']);
        }

        return $subscription;
    }

    private function amountsFor(Subscription $subscription): array
    {
        return Payment::where('subscription_id', $subscription->id)->orderBy('id')->pluck('amount')->all();
    }

    // ---------------------------------------------------------------
    // Splitting the amount
    // ---------------------------------------------------------------

    public function test_pays_the_oldest_owing_subscription_first_and_the_last_piece_is_partial(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();

        // Created first (lower id) but starts later: starts_on decides, not the id.
        $current = $this->owing($subscriber, '50.00', state: null, attributes: [
            'status' => SubscriptionStatus::PendingPayment,
            'starts_on' => '2026-12-09',
            'ends_on' => '2027-01-07',
            'created_at' => Carbon::create(2026, 12, 9, 9, 0, 0),
        ]);
        $older = $this->owing($subscriber, '30.00', attributes: ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-30']);
        // Same start as $older, higher id: paid after it.
        $sameStart = $this->owing($subscriber, '20.00', '5.00', attributes: ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-30']);
        $cancelled = $this->owing($subscriber, '99.00', state: 'cancelled', attributes: ['starts_on' => '2026-09-01', 'ends_on' => '2026-09-30']);

        $this->collect($subscriber, ['amount' => '60.00', 'method' => 'bank_transfer', 'reference' => 'TR-7'], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHas('success', 'Payment Collected Successfully');

        $this->assertSame(['30.00'], $this->amountsFor($older));
        $this->assertSame(['5.00', '15.00'], $this->amountsFor($sameStart));
        $this->assertSame(['15.00'], $this->amountsFor($current));
        $this->assertSame([], $this->amountsFor($cancelled));

        $this->assertSame('0.00', $older->fresh()->remainingAmount());
        $this->assertSame('0.00', $sameStart->fresh()->remainingAmount());
        $this->assertSame('35.00', $current->fresh()->remainingAmount());
        $this->assertSame(SubscriptionStatus::PendingPayment, $current->fresh()->status);

        $new = Payment::where('reference', 'TR-7')->get();
        $this->assertCount(3, $new);
        $this->assertTrue($new->every(fn (Payment $payment): bool => $payment->recorded_by === $employee->id
            && $payment->paid_on->format('Y-m-d') === '2026-12-09'
            && $payment->status === PaymentStatus::Confirmed));
        // One token per row (the unique index); the submitted one is on the first piece.
        $this->assertCount(3, $new->pluck('form_token')->unique());
    }

    public function test_amounts_are_split_to_the_exact_cent(): void
    {
        $subscriber = Subscriber::factory()->create();
        $first = $this->owing($subscriber, '0.10', attributes: ['starts_on' => '2026-09-01', 'ends_on' => '2026-09-30']);
        $second = $this->owing($subscriber, '10.20', '10.00', attributes: ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-30']);
        $third = $this->owing($subscriber, '33.33', attributes: ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);

        $this->collect($subscriber, ['amount' => '0.25'])->assertSessionHasNoErrors();

        $this->assertSame(['0.10'], $this->amountsFor($first));
        $this->assertSame(['10.00', '0.15'], $this->amountsFor($second));
        $this->assertSame([], $this->amountsFor($third));

        $this->collect($subscriber, ['amount' => '33.38'])->assertSessionHasNoErrors();

        $this->assertSame(['10.00', '0.15', '0.05'], $this->amountsFor($second));
        $this->assertSame(['33.33'], $this->amountsFor($third));
        $this->assertSame('0.00', app(SubscriptionService::class)->owedBy($subscriber->fresh()));
    }

    public function test_each_fully_paid_pending_subscription_becomes_active_or_scheduled(): void
    {
        $subscriber = Subscriber::factory()->create();
        $startsToday = $this->owing($subscriber, '20.00', state: null, attributes: ['starts_on' => '2026-12-09', 'ends_on' => '2027-01-07']);
        $startsLater = $this->owing($subscriber, '30.00', state: null, attributes: ['starts_on' => '2026-12-20', 'ends_on' => '2027-01-18']);

        $this->collect($subscriber, ['amount' => '50.00'])->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::Active, $startsToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Scheduled, $startsLater->fresh()->status);
    }

    public function test_a_renewal_paid_late_starts_on_the_payment_day(): void
    {
        $subscriber = Subscriber::factory()->create();
        $previous = $this->owing($subscriber, '40.00', '40.00', attributes: ['starts_on' => '2026-11-06', 'ends_on' => '2026-12-05']);
        $renewal = $this->owing($subscriber, '40.00', state: null, attributes: [
            'previous_subscription_id' => $previous->id,
            'starts_on' => '2026-12-06',
            'ends_on' => '2027-01-04',
            'created_at' => Carbon::create(2026, 12, 2, 9, 0, 0),
        ]);

        $this->collect($subscriber, ['amount' => '40.00'])->assertSessionHasNoErrors();

        $renewal->refresh();
        $this->assertSame(SubscriptionStatus::Active, $renewal->status);
        $this->assertSame('2026-12-09', $renewal->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-07', $renewal->ends_on->format('Y-m-d'));
    }

    public function test_an_hourly_subscription_paid_after_its_end_becomes_expired(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 9, 14, 0, 0));
        $subscriber = Subscriber::factory()->create();
        // Today 10:00–12:00, awaiting payment.
        $hourly = Subscription::factory()->for($subscriber)->hourly()->create(['price_snapshot' => '20.00']);

        $this->collect($subscriber, ['amount' => '20.00'])->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::Expired, $hourly->fresh()->status);
        $this->assertSame(['20.00'], $this->amountsFor($hourly));
    }

    // ---------------------------------------------------------------
    // Refusals
    // ---------------------------------------------------------------

    public function test_amount_over_the_total_owed_is_refused_with_the_total(): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->owing($subscriber, '30.00', '10.00');
        $this->owing($subscriber, '13.63', attributes: ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);

        $this->collect($subscriber, ['amount' => '33.64'])
            ->assertSessionHasErrors(['amount' => "The amount is more than the total remaining balance (\u{2066}33.63 ILS\u{2069})."], null, self::BAG);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_subscriber_who_owes_nothing_is_refused(): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->owing($subscriber, '30.00', '30.00');
        // A cancelled subscription's balance is never owed.
        $this->owing($subscriber, '50.00', state: 'cancelled');

        $this->collect($subscriber)
            ->assertSessionHasErrors(['payment' => 'This subscriber owes nothing.'], null, self::BAG);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_date_before_the_latest_covered_subscription_was_added_refuses_the_whole_collection(): void
    {
        $subscriber = Subscriber::factory()->create();
        $older = $this->owing($subscriber, '30.00', attributes: ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-30']);
        $newer = $this->owing($subscriber, '30.00', attributes: [
            'starts_on' => '2026-11-01',
            'ends_on' => '2026-11-30',
            'created_at' => Carbon::create(2026, 12, 5, 16, 0, 0),
        ]);

        $this->collect($subscriber, ['amount' => '40.00', 'paid_on' => '2026-12-04'])
            ->assertSessionHasErrors(['paid_on' => "The payment date can't be before 2026-12-05, when a subscription this payment covers was added."], null, self::BAG);

        $this->assertDatabaseCount('payments', 0);

        // The same date is fine when the amount only reaches the older subscription.
        $this->collect($subscriber, ['amount' => '30.00', 'paid_on' => '2026-12-04'])->assertSessionHasNoErrors();

        $this->assertSame(['30.00'], $this->amountsFor($older));
        $this->assertSame([], $this->amountsFor($newer));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'zero amount' => [['amount' => '0.00'], 'amount'],
            'negative amount' => [['amount' => '-5'], 'amount'],
            'three decimals' => [['amount' => '1.005'], 'amount'],
            'future date' => [['paid_on' => '2026-12-10'], 'paid_on'],
            'unknown method' => [['method' => 'cheque'], 'method'],
            'missing token' => [['form_token' => ''], 'form_token'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_refused_in_the_collect_error_bag(array $payload, string $field): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->owing($subscriber, '30.00');

        $this->collect($subscriber, $payload)->assertSessionHasErrors([$field], null, self::BAG);

        $this->assertDatabaseCount('payments', 0);
    }

    // ---------------------------------------------------------------
    // One-time form token
    // ---------------------------------------------------------------

    public function test_resubmitting_the_same_form_records_nothing_more(): void
    {
        $user = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $this->owing($subscriber, '30.00');
        $this->owing($subscriber, '20.00', attributes: ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        $token = (string) Str::uuid();

        $this->collect($subscriber, ['amount' => '50.00', 'form_token' => $token], $user)
            ->assertSessionHas('success', 'Payment Collected Successfully');

        // Nothing is owed now, but the resubmit is recognised by its token first.
        $this->collect($subscriber, ['amount' => '50.00', 'form_token' => $token], $user)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHas('success', 'Payment Already Recorded');

        $this->assertDatabaseCount('payments', 2);
    }

    public function test_form_token_used_for_another_subscriber_is_refused(): void
    {
        $first = Subscriber::factory()->create();
        $second = Subscriber::factory()->create();
        $this->owing($first, '30.00');
        $owed = $this->owing($second, '30.00');
        $token = (string) Str::uuid();

        $this->collect($first, ['form_token' => $token])->assertSessionHasNoErrors();

        $this->collect($second, ['form_token' => $token])
            ->assertSessionHasErrors(['payment' => 'This form was already used.'], null, self::BAG);

        $this->assertSame([], $this->amountsFor($owed));
    }

    // ---------------------------------------------------------------
    // Page and access
    // ---------------------------------------------------------------

    public function test_page_shows_the_collect_form_only_when_something_is_owed_next_to_the_subscription_forms(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = $this->owing($subscriber, '30.00');
        $employee = User::factory()->employee()->create();

        $this->actingAs($employee)->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee(route('subscribers.payments.collect', $subscriber))
            ->assertSee(route('subscriptions.payments.store', $subscription));

        Payment::factory()->for($subscription)->create(['amount' => '30.00']);

        $this->actingAs($employee)->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertDontSee(route('subscribers.payments.collect', $subscriber));
    }

    public function test_refusal_is_shown_on_the_page(): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->owing($subscriber, '30.00');

        $this->collect($subscriber, ['amount' => '30.01'])
            ->assertRedirect(route('subscribers.show', $subscriber));

        $this->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee('The amount is more than the total remaining balance');
    }

    public function test_per_subscription_payment_still_works_beside_it(): void
    {
        $subscriber = Subscriber::factory()->create();
        $older = $this->owing($subscriber, '30.00');
        $newer = $this->owing($subscriber, '20.00', attributes: ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);

        // The per-subscription form pays the newer one even though an older one owes.
        $this->actingAs(User::factory()->employee()->create())
            ->post(route('subscriptions.payments.store', $newer), [
                'amount' => '20.00',
                'paid_on' => '2026-12-09',
                'method' => 'cash',
                'form_token' => (string) Str::uuid(),
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Payment Recorded Successfully');

        $this->assertSame(['20.00'], $this->amountsFor($newer));
        $this->assertSame([], $this->amountsFor($older));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->owing($subscriber, '30.00');

        $this->post(route('subscribers.payments.collect', $subscriber), [
            'amount' => '10.00',
            'paid_on' => '2026-12-09',
            'method' => 'cash',
            'form_token' => (string) Str::uuid(),
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('payments', 0);
    }
}
