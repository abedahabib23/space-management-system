<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Demo payments (local only), matching the statuses SubscriptionSeeder set:
 * - active, scheduled, frozen and expired periods are paid in full (larger prices in two parts),
 *   except the oldest expired period of a subscriber with nothing else, which keeps a balance;
 * - the first period awaiting payment has a partial payment, the others none;
 * - cancelled periods have none;
 * - the first active period also has a duplicate payment the Admin voided.
 * Every payment is dated on the day the period was added (never earlier — D-24, never in the future).
 */
class PaymentSeeder extends Seeder
{
    /** @var Collection<int, int> */
    private Collection $staffIds;

    private int $methodIndex = 0;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('PaymentSeeder: demo data is never seeded in production.');

            return;
        }

        if (Payment::withTrashed()->exists()) {
            $this->command?->warn('PaymentSeeder: payments already exist; skipped.');

            return;
        }

        $this->staffIds = User::query()->where('is_active', true)->pluck('id');
        $adminId = User::query()->where('role', UserRole::Admin->value)->where('is_active', true)->value('id');
        $subscriptions = Subscription::query()->with('subscriber:id,is_active')->orderBy('id')->get();

        if ($this->staffIds->isEmpty() || $subscriptions->isEmpty()) {
            $this->command?->warn('PaymentSeeder: run UserSeeder and SubscriptionSeeder first; skipped.');

            return;
        }

        $owing = $this->oldestExpiredAlone($subscriptions);
        $firstPending = $subscriptions->first(fn (Subscription $s): bool => $s->status === SubscriptionStatus::PendingPayment);
        $firstActive = $subscriptions->first(fn (Subscription $s): bool => $s->status === SubscriptionStatus::Active);

        foreach ($subscriptions as $subscription) {
            $price = (string) $subscription->price_snapshot;
            $paidOn = $subscription->created_at->copy()->startOfDay();

            match (true) {
                $subscription->status === SubscriptionStatus::Cancelled => null,
                $subscription->status === SubscriptionStatus::PendingPayment => $subscription->is($firstPending)
                    ? $this->pay($subscription, bcdiv($price, '2', 2), $paidOn)
                    : null,
                $subscription->is($owing) => $this->pay($subscription, bcdiv($price, '2', 2), $paidOn),
                bccomp($price, '100', 2) >= 0 => $this->payInTwo($subscription, $price, $paidOn),
                default => $this->pay($subscription, $price, $paidOn),
            };
        }

        if ($firstActive !== null && $adminId !== null) {
            $duplicate = $this->pay($firstActive, (string) $firstActive->price_snapshot, $firstActive->created_at->copy()->startOfDay());
            $duplicate->forceFill([
                'status' => PaymentStatus::Voided,
                'voided_by' => $adminId,
                'voided_at' => now(),
                'void_reason' => 'Recorded twice by mistake.',
            ])->save();
        }
    }

    /**
     * The expired period, oldest start first, of an active subscriber with no other
     * subscription that isn't cancelled — so it doesn't contradict BR-06 for a later one.
     *
     * @param  Collection<int, Subscription>  $subscriptions
     */
    private function oldestExpiredAlone(Collection $subscriptions): ?Subscription
    {
        return $subscriptions
            ->filter(fn (Subscription $s): bool => $s->status === SubscriptionStatus::Expired
                && $s->subscriber->is_active
                && $subscriptions->where('subscriber_id', $s->subscriber_id)
                    ->reject(fn (Subscription $other): bool => $other->status === SubscriptionStatus::Cancelled)
                    ->count() === 1)
            ->sortBy(fn (Subscription $s): string => $s->starts_on->format('Y-m-d'))
            ->first();
    }

    private function payInTwo(Subscription $subscription, string $price, Carbon $paidOn): void
    {
        $first = bcdiv($price, '2', 2);
        $this->pay($subscription, $first, $paidOn);
        $this->pay($subscription, bcsub($price, $first, 2), $paidOn->copy()->addDay()->min(today()));
    }

    private function pay(Subscription $subscription, string $amount, Carbon $paidOn): Payment
    {
        $methods = PaymentMethod::cases();
        $method = $methods[$this->methodIndex++ % count($methods)];

        $payment = new Payment;
        $payment->forceFill([
            'subscription_id' => $subscription->id,
            'recorded_by' => $this->staffIds->random(),
            'amount' => $amount,
            'paid_on' => $paidOn,
            'method' => $method,
            'reference' => $method === PaymentMethod::BankTransfer ? 'TRX-'.Str::upper(Str::random(6)) : null,
            'form_token' => (string) Str::uuid(),
            'status' => PaymentStatus::Confirmed,
        ])->save();

        return $payment;
    }
}
