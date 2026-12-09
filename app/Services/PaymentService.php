<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
     * Records a payment. The subscription row is locked so two simultaneous payments
     * can't both fit in the same remaining balance. The form token makes a double
     * submit return the first payment instead of recording it twice.
     *
     * @param  array<string, mixed>  $data  amount, paid_on (Y-m-d), method, reference, form_token
     */
    public function record(Subscription $subscription, array $data, ?int $userId = null): Payment
    {
        $errorBag = 'payment-'.$subscription->id;

        try {
            return DB::transaction(function () use ($subscription, $data, $userId, $errorBag): Payment {
                $locked = Subscription::whereKey($subscription->id)->lockForUpdate()->first();

                $existing = Payment::where('form_token', $data['form_token'])->first();

                if ($existing !== null) {
                    return $this->alreadyRecorded($existing, $subscription, $errorBag);
                }

                if ($locked === null || $locked->status === SubscriptionStatus::Cancelled) {
                    throw ValidationException::withMessages([
                        'payment' => __("Payments can't be recorded on a cancelled subscription."),
                    ])->errorBag($errorBag);
                }

                $paidOn = Carbon::createFromFormat('!Y-m-d', $data['paid_on']);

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

                $amount = bcadd((string) $data['amount'], '0', 2);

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
                $payment->form_token = $data['form_token'];
                $payment->status = PaymentStatus::Confirmed;
                $payment->recorded_by = $userId ?? Auth::id();
                $payment->save();

                if (bccomp(bcsub($remaining, $amount, 2), '0', 2) === 0 && $locked->status === SubscriptionStatus::PendingPayment) {
                    $this->subscriptions->markFullyPaid($locked);
                }

                return $payment;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // A simultaneous submit of the same form won the race. Checked outside the
            // transaction: PostgreSQL refuses further queries in a failed transaction.
            $existing = Payment::where('form_token', $data['form_token'])->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->alreadyRecorded($existing, $subscription, $errorBag);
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
