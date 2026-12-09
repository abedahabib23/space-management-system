<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VoidPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function void(Payment $payment, array $payload, User $user): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('subscribers.show', $payment->subscription->subscriber_id))
            ->patch(route('payments.void', $payment), $payload);
    }

    #[DataProvider('subscriptionStates')]
    public function test_admin_voids_a_payment_and_the_subscription_status_does_not_change(string $state, SubscriptionStatus $status, string $amount): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();
        $factory = Subscription::factory();
        $subscription = ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create(['price_snapshot' => '50.00']);
        $payment = Payment::factory()->for($subscription)->create(['amount' => $amount]);

        $this->void($payment, ['void_reason' => 'Wrong amount.', 'voided_by' => $other->id], $admin)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success', 'Payment Voided Successfully');

        $payment->refresh();
        $this->assertSame(PaymentStatus::Voided, $payment->status);
        $this->assertSame($admin->id, $payment->voided_by);
        $this->assertSame('2026-12-09 10:00:00', $payment->voided_at->format('Y-m-d H:i:s'));
        $this->assertSame('Wrong amount.', $payment->void_reason);
        $this->assertSame($amount, $payment->amount);

        $subscription->refresh();
        $this->assertSame($status, $subscription->status);
        $this->assertSame('50.00', $subscription->remainingAmount());
    }

    /**
     * @return array<string, array{string, SubscriptionStatus, string}>
     */
    public static function subscriptionStates(): array
    {
        return [
            'active, fully paid' => ['active', SubscriptionStatus::Active, '50.00'],
            'pending payment, partly paid' => ['pendingPayment', SubscriptionStatus::PendingPayment, '20.00'],
        ];
    }

    public function test_employee_cannot_void_and_sees_no_void_control(): void
    {
        $employee = User::factory()->employee()->create();
        $payment = Payment::factory()->for(Subscription::factory()->active())->create();

        $this->void($payment, ['void_reason' => 'Wrong amount.'], $employee)->assertForbidden();

        $payment->refresh();
        $this->assertSame(PaymentStatus::Confirmed, $payment->status);
        $this->assertNull($payment->voided_by);

        $page = route('subscribers.show', $payment->subscription->subscriber_id);

        $this->actingAs($employee)->get($page)->assertOk()
            ->assertSee('10.00')
            ->assertDontSee(route('payments.void', $payment));

        $this->actingAs(User::factory()->admin()->create())->get($page)->assertOk()
            ->assertSee(route('payments.void', $payment));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $payment = Payment::factory()->create();

        $this->patch(route('payments.void', $payment), ['void_reason' => 'Wrong amount.'])
            ->assertRedirect(route('login'));

        $this->assertSame(PaymentStatus::Confirmed, $payment->fresh()->status);
    }

    #[DataProvider('invalidReasons')]
    public function test_invalid_reason_is_refused_in_the_payment_error_bag(string $reason): void
    {
        $payment = Payment::factory()->create();

        $this->void($payment, ['void_reason' => $reason], User::factory()->admin()->create())
            ->assertRedirect(route('subscribers.show', $payment->subscription->subscriber_id))
            ->assertSessionHasErrors('void_reason', null, 'void-'.$payment->id)
            ->assertSessionDoesntHaveErrors('void_reason');

        $this->assertSame(PaymentStatus::Confirmed, $payment->fresh()->status);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidReasons(): array
    {
        return [
            'missing' => [''],
            'longer than 500 characters' => [str_repeat('a', 501)],
        ];
    }

    public function test_reason_of_500_characters_is_accepted(): void
    {
        $payment = Payment::factory()->create();

        $this->void($payment, ['void_reason' => str_repeat('a', 500)], User::factory()->admin()->create())
            ->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::Voided, $payment->fresh()->status);
    }

    public function test_voiding_twice_is_refused_and_keeps_the_first_void(): void
    {
        $payment = Payment::factory()->voided()->create();
        $firstVoider = $payment->voided_by;

        $this->void($payment, ['void_reason' => 'Again.'], User::factory()->admin()->create())
            ->assertSessionHasErrors(['payment' => 'This payment is already voided.'], null, 'void-'.$payment->id);

        $payment->refresh();
        $this->assertSame($firstVoider, $payment->voided_by);
        $this->assertSame('Recorded by mistake.', $payment->void_reason);
    }
}
