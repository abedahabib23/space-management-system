<?php

namespace Tests\Unit\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Subscription::paidAmount(), remainingAmount() and canReceivePayment(): exact 2-decimal
 * strings, only confirmed payments count, never below zero. Covers both paths: the paid_sum
 * aggregate already loaded (as SubscriberService::find() loads it) and the fallback query.
 */
class SubscriptionPaymentBalanceTest extends TestCase
{
    use RefreshDatabase;

    private function withAggregate(string $price, mixed $paidSum, SubscriptionStatus $status = SubscriptionStatus::Active): Subscription
    {
        $subscription = new Subscription;
        $subscription->price_snapshot = $price;
        $subscription->status = $status;
        $subscription->setAttribute('paid_sum', $paidSum);

        return $subscription;
    }

    #[DataProvider('aggregateBalances')]
    public function test_balance_from_the_loaded_aggregate(string $price, mixed $paidSum, string $paid, string $remaining): void
    {
        $subscription = $this->withAggregate($price, $paidSum);

        $this->assertSame($paid, $subscription->paidAmount());
        $this->assertSame($remaining, $subscription->remainingAmount());
    }

    /**
     * @return array<string, array{string, mixed, string, string}>
     */
    public static function aggregateBalances(): array
    {
        return [
            'no payment (withSum gives NULL)' => ['50.00', null, '0.00', '50.00'],
            'partial, integer sum' => ['50.00', 20, '20.00', '30.00'],
            'partial, numeric string sum (PostgreSQL)' => ['50.00', '20.5', '20.50', '29.50'],
            'fully paid' => ['50.00', '50.00', '50.00', '0.00'],
            'float sum 0.70 + 0.10 (SQLite)' => ['0.80', 0.7 + 0.1, '0.80', '0.00'],
            'float sum 33.33 x 3 (SQLite)' => ['99.99', 33.33 + 33.33 + 33.33, '99.99', '0.00'],
            'paid above the price is never negative' => ['50.00', '60.00', '60.00', '0.00'],
        ];
    }

    public function test_balance_without_the_aggregate_counts_only_confirmed_payments(): void
    {
        $empty = Subscription::factory()->create(['price_snapshot' => '50.00']);
        $partial = Subscription::factory()->create(['price_snapshot' => '50.00']);
        $floatTrap = Subscription::factory()->create(['price_snapshot' => '0.80']);
        $thirds = Subscription::factory()->create(['price_snapshot' => '99.99']);

        Payment::factory()->for($partial)->create(['amount' => '20.50']);
        Payment::factory()->for($partial)->voided()->create(['amount' => '29.50']);
        Payment::factory()->for($floatTrap)->create(['amount' => '0.70']);
        Payment::factory()->for($floatTrap)->create(['amount' => '0.10']);
        Payment::factory()->for($floatTrap)->voided()->create(['amount' => '0.80']);
        Payment::factory()->count(3)->for($thirds)->create(['amount' => '33.33']);

        $this->assertSame(['0.00', '50.00'], [$empty->fresh()->paidAmount(), $empty->fresh()->remainingAmount()]);
        $this->assertSame(['20.50', '29.50'], [$partial->fresh()->paidAmount(), $partial->fresh()->remainingAmount()]);
        $this->assertSame(['0.80', '0.00'], [$floatTrap->fresh()->paidAmount(), $floatTrap->fresh()->remainingAmount()]);
        $this->assertSame(['99.99', '0.00'], [$thirds->fresh()->paidAmount(), $thirds->fresh()->remainingAmount()]);
    }

    #[DataProvider('paymentAllowed')]
    public function test_can_receive_payment_only_when_not_cancelled_and_something_is_owed(SubscriptionStatus $status, ?string $paidSum, bool $allowed): void
    {
        $this->assertSame($allowed, $this->withAggregate('50.00', $paidSum, $status)->canReceivePayment());
    }

    /**
     * @return array<string, array{SubscriptionStatus, ?string, bool}>
     */
    public static function paymentAllowed(): array
    {
        return [
            'pending payment, nothing paid' => [SubscriptionStatus::PendingPayment, null, true],
            'expired with a balance' => [SubscriptionStatus::Expired, '10.00', true],
            'active, fully paid' => [SubscriptionStatus::Active, '50.00', false],
            'cancelled with a balance' => [SubscriptionStatus::Cancelled, null, false],
        ];
    }
}
