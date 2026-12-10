<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manual payments (D-01): recording a full or partial payment on a subscription,
 * and voiding a wrong one. Payments are never edited or deleted (BR-05).
 * Amounts are decimal strings handled with bcmath, never floats.
 */
class PaymentService
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /**
     * Records a payment. The subscriber row is locked first, then the subscription row (the
     * order collect() uses: marking a renewal paid touches the period before it), so two
     * simultaneous payments can't both fit in the same remaining balance. The form token
     * makes a double submit return the first payment instead of recording it twice.
     *
     * @param  array<string, mixed>  $data  amount, paid_on (Y-m-d), method, reference, form_token
     */
    public function record(Subscription $subscription, array $data, ?int $userId = null): Payment
    {
        $errorBag = 'payment-'.$subscription->id;

        try {
            return DB::transaction(function () use ($subscription, $data, $userId, $errorBag): Payment {
                Subscriber::whereKey($subscription->subscriber_id)->lockForUpdate()->first();

                $locked = Subscription::whereKey($subscription->id)->lockForUpdate()->first();

                // Deleted rows keep their token (the unique index covers them), so they are searched too.
                $existing = Payment::withTrashed()->where('form_token', $data['form_token'])->first();

                if ($existing !== null) {
                    return $this->alreadyRecorded($existing, $subscription, $errorBag);
                }

                if ($locked === null) {
                    throw ValidationException::withMessages([
                        'payment' => __("Payments can't be recorded on a cancelled subscription."),
                    ])->errorBag($errorBag);
                }

                $amount = bcadd((string) $data['amount'], '0', 2);
                $paidOn = Carbon::createFromFormat('!Y-m-d', $data['paid_on']);

                return $this->storeOn($locked, $amount, $paidOn, $data, $data['form_token'], $userId, $errorBag);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // A simultaneous submit of the same form won the race. Checked outside the
            // transaction: PostgreSQL refuses further queries in a failed transaction.
            $existing = Payment::withTrashed()->where('form_token', $data['form_token'])->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->alreadyRecorded($existing, $subscription, $errorBag);
        }
    }

    /**
     * Records one payment over the subscriber's balance, split over the subscriptions that
     * still owe something, oldest first (D-38…D-41). The subscriber row is locked, then the
     * subscriptions, the order record() uses. Each piece is stored with the same checks as
     * record(); the first one carries the form token, so a double submit returns it.
     *
     * @param  array<string, mixed>  $data  amount, paid_on (Y-m-d), method, reference, form_token
     * @return Collection<int, Payment>
     */
    public function collect(Subscriber $subscriber, array $data, ?int $userId = null): Collection
    {
        $errorBag = 'collect-payment';

        try {
            return DB::transaction(function () use ($subscriber, $data, $userId, $errorBag): Collection {
                $locked = Subscriber::whereKey($subscriber->id)->lockForUpdate()->first();

                if ($locked === null) {
                    throw ValidationException::withMessages([
                        'payment' => __('This subscriber was deleted.'),
                    ])->errorBag($errorBag);
                }

                $existing = Payment::withTrashed()->where('form_token', $data['form_token'])->first();

                if ($existing !== null) {
                    return $this->alreadyCollected($existing, $locked, $errorBag);
                }

                $owing = Subscription::query()
                    ->where('subscriber_id', $locked->id)
                    ->where('status', '!=', SubscriptionStatus::Cancelled->value)
                    ->withSum(['payments as paid_sum' => fn (Builder $query) => $query->where('status', PaymentStatus::Confirmed->value)], 'amount')
                    ->orderBy('starts_on')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->filter(fn (Subscription $subscription): bool => bccomp($subscription->remainingAmount(), '0', 2) > 0);

                $total = $owing->reduce(fn (string $sum, Subscription $subscription): string => bcadd($sum, $subscription->remainingAmount(), 2), '0.00');

                if (bccomp($total, '0', 2) === 0) {
                    throw ValidationException::withMessages([
                        'payment' => __('This subscriber owes nothing.'),
                    ])->errorBag($errorBag);
                }

                // Amount > 0 and a date not in the future are checked by CollectPaymentRequest
                // and again for each piece by storeOn().
                $amount = bcadd((string) $data['amount'], '0', 2);
                $paidOn = Carbon::createFromFormat('!Y-m-d', $data['paid_on']);

                if (bccomp($amount, $total, 2) > 0) {
                    throw ValidationException::withMessages([
                        'amount' => __('The amount is more than the total remaining balance (:amount).', [
                            'amount' => $this->subscriptions->isolatedAmount($total),
                        ]),
                    ])->errorBag($errorBag);
                }

                $pieces = [];
                $left = $amount;

                foreach ($owing as $subscription) {
                    if (bccomp($left, '0', 2) <= 0) {
                        break;
                    }

                    $remaining = $subscription->remainingAmount();
                    $pay = bccomp($left, $remaining, 2) < 0 ? $left : $remaining;
                    $pieces[] = [$subscription, $pay];
                    $left = bcsub($left, $pay, 2);
                }

                // Owner decision 2026-12-09 (as in record()): not earlier than the day any
                // subscription this payment covers was added.
                $latestStart = collect($pieces)
                    ->map(fn (array $piece): Carbon => $piece[0]->created_at->copy()->startOfDay())
                    ->max();

                if ($paidOn->lt($latestStart)) {
                    throw ValidationException::withMessages([
                        'paid_on' => __("The payment date can't be before :date, when a subscription this payment covers was added.", [
                            'date' => $latestStart->format('Y-m-d'),
                        ]),
                    ])->errorBag($errorBag);
                }

                $payments = new Collection;

                foreach ($pieces as $index => [$subscription, $pay]) {
                    $token = $index === 0 ? $data['form_token'] : (string) Str::uuid();
                    $payments->push($this->storeOn($subscription, $pay, $paidOn, $data, $token, $userId, $errorBag));
                }

                return $payments;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // As in record(): a simultaneous submit of the same form won the race.
            $existing = Payment::withTrashed()->where('form_token', $data['form_token'])->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->alreadyCollected($existing, $subscriber, $errorBag);
        }
    }

    /**
     * Voids a confirmed payment in one conditional update, so it can't be voided twice.
     * The subscription status never changes (D-17); the amount goes back to the balance.
     * Returns the subscriber id, for the redirect.
     */
    public function void(Payment $payment, string $reason, ?int $userId = null): int
    {
        $subscriberId = (int) $payment->subscription()->value('subscriber_id');

        // The subscriber row is locked (the order create() and renew() use), so a void can't
        // slip in while they check that nothing is owed (BR-06).
        DB::transaction(function () use ($payment, $reason, $userId, $subscriberId): void {
            Subscriber::whereKey($subscriberId)->lockForUpdate()->first();

            $updated = Payment::whereKey($payment->id)
                ->where('status', PaymentStatus::Confirmed->value)
                ->update([
                    'status' => PaymentStatus::Voided->value,
                    'voided_by' => $userId ?? Auth::id(),
                    'voided_at' => now(),
                    'void_reason' => $reason,
                ]);

            if ($updated === 0) {
                throw ValidationException::withMessages([
                    'payment' => __('This payment is already voided.'),
                ])->errorBag('void-'.$payment->id);
            }
        });

        return $subscriberId;
    }

    /**
     * All the subscriber's payments, newest first, in one query.
     * Expects the subscriptions loaded by SubscriberService::find().
     *
     * @return Collection<int, Payment>
     */
    public function history(Subscriber $subscriber): Collection
    {
        $subscriptions = $subscriber->subscriptions->keyBy('id');

        if ($subscriptions->isEmpty()) {
            return new Collection;
        }

        $payments = Payment::query()
            ->select(['id', 'subscription_id', 'amount', 'paid_on', 'method', 'reference', 'status', 'recorded_by', 'voided_by', 'voided_at', 'void_reason'])
            ->whereIn('subscription_id', $subscriptions->keys())
            ->with(['recorder:id,name', 'voider:id,name'])
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get();

        // The page already has the subscriptions with their plan; reuse them.
        foreach ($payments as $payment) {
            $payment->setRelation('subscription', $subscriptions->get($payment->subscription_id));
        }

        return $payments;
    }

    /**
     * What the subscriber still owes over all subscriptions that aren't cancelled.
     * Expects the subscriptions loaded by SubscriberService::find() (with paid_sum).
     */
    public function remainingForSubscriber(Subscriber $subscriber): string
    {
        return $subscriber->subscriptions
            ->reject(fn (Subscription $subscription): bool => $subscription->status === SubscriptionStatus::Cancelled)
            ->reduce(fn (string $total, Subscription $subscription): string => bcadd($total, $subscription->remainingAmount(), 2), '0.00');
    }

    /**
     * Stores one payment on a locked subscription, with the checks record() has always made,
     * and marks a pending subscription paid when nothing is left to pay.
     *
     * @param  array<string, mixed>  $data  method, reference
     */
    private function storeOn(Subscription $locked, string $amount, Carbon $paidOn, array $data, string $token, ?int $userId, string $errorBag): Payment
    {
        if ($locked->status === SubscriptionStatus::Cancelled) {
            throw ValidationException::withMessages([
                'payment' => __("Payments can't be recorded on a cancelled subscription."),
            ])->errorBag($errorBag);
        }

        if ($paidOn->gt(today())) {
            throw ValidationException::withMessages([
                'paid_on' => __("The payment date can't be in the future."),
            ])->errorBag($errorBag);
        }

        // Owner decision 2026-12-09: not earlier than the day the subscription was added.
        if ($paidOn->lt($locked->created_at->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'paid_on' => __("The payment date can't be before the subscription was added."),
            ])->errorBag($errorBag);
        }

        if (bccomp($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('Enter an amount greater than zero.'),
            ])->errorBag($errorBag);
        }

        $remaining = $locked->remainingAmount();

        if (bccomp($amount, $remaining, 2) > 0) {
            throw ValidationException::withMessages([
                'amount' => bccomp($remaining, '0', 2) === 0
                    ? __('This subscription is already fully paid.')
                    : __('The amount is more than the remaining balance.'),
            ])->errorBag($errorBag);
        }

        $payment = new Payment;
        $payment->subscription_id = $locked->id;
        $payment->amount = $amount;
        $payment->paid_on = $paidOn;
        $payment->method = PaymentMethod::from($data['method']);
        $payment->reference = $data['reference'] ?? null;
        $payment->form_token = $token;
        $payment->status = PaymentStatus::Confirmed;
        $payment->recorded_by = $userId ?? Auth::id();
        $payment->save();

        if (bccomp(bcsub($remaining, $amount, 2), '0', 2) === 0 && $locked->status === SubscriptionStatus::PendingPayment) {
            $this->subscriptions->markFullyPaid($locked);
        }

        return $payment;
    }

    /**
     * A collect form sent twice returns its first payment; a token used for another
     * subscriber's payment is refused.
     *
     * @return Collection<int, Payment>
     */
    private function alreadyCollected(Payment $existing, Subscriber $subscriber, string $errorBag): Collection
    {
        $ownerId = Subscription::withTrashed()->whereKey($existing->subscription_id)->value('subscriber_id');

        if ((int) $ownerId !== (int) $subscriber->id) {
            throw ValidationException::withMessages([
                'payment' => __('This form was already used.'),
            ])->errorBag($errorBag);
        }

        return collect([$existing]);
    }

    private function alreadyRecorded(Payment $existing, Subscription $subscription, string $errorBag): Payment
    {
        if ((int) $existing->subscription_id !== (int) $subscription->id) {
            throw ValidationException::withMessages([
                'payment' => __('This form was already used.'),
            ])->errorBag($errorBag);
        }

        return $existing;
    }
}
