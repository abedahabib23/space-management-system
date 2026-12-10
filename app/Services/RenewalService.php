<?php

namespace App\Services;

use App\Enums\FreezeStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renewal (D-07, D-25, D-26, BR-06): a new period on the plan's current terms that
 * follows the one it renews (previous_subscription_id). A service of its own because
 * PaymentService already depends on SubscriptionService.
 */
class RenewalService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly PaymentService $payments,
        private readonly SubscriberService $subscribers,
    ) {}

    /**
     * Why this subscription can't be renewed now, or null when it can.
     * Works on the data loaded by SubscriberService::find().
     */
    public function refusal(Subscription $subscription, Subscriber $loaded): ?string
    {
        if ($subscription->isHourly()) {
            return __("Hourly subscriptions can't be frozen or renewed. For more time, add a new hourly subscription.");
        }

        $hasFreeze = $subscription->freezes->contains(fn (SubscriptionFreeze $freeze): bool => in_array($freeze->status, FreezeStatus::open(), true));

        if ($subscription->status === SubscriptionStatus::Frozen || $hasFreeze) {
            return __("This subscription is frozen or has a planned freeze, so it can't be renewed.");
        }

        if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Expired], true)) {
            return __('Only an active or expired subscription can be renewed.');
        }

        $successors = $loaded->subscriptions->filter(fn (Subscription $other): bool => (int) $other->previous_subscription_id === $subscription->id
            && $other->status !== SubscriptionStatus::Cancelled);

        if ($successors->contains(fn (Subscription $other): bool => in_array($other->status, SubscriptionStatus::blocking(), true))) {
            return __('This subscription already has an open renewal.');
        }

        if ($successors->isNotEmpty()) {
            return __('This period was already renewed. Renew the latest period.');
        }

        // Only the newest period may be renewed: an older expired one would fork the chain.
        $hasNewer = $loaded->subscriptions->contains(fn (Subscription $other): bool => $other->id > $subscription->id
            && $other->status !== SubscriptionStatus::Cancelled
            && ! $other->isHourly());

        if ($hasNewer) {
            return __('Only the latest period can be renewed.');
        }

        if ($subscription->status === SubscriptionStatus::Active && $subscription->ends_on->gt(today()->addDays(SubscriptionService::NEAR_EXPIRY_DAYS))) {
            return __('This subscription can be renewed from :date.', [
                'date' => $subscription->ends_on->copy()->subDays(SubscriptionService::NEAR_EXPIRY_DAYS)->format('Y-m-d'),
            ]);
        }

        $hasOtherCurrent = $loaded->subscriptions->contains(fn (Subscription $other): bool => $other->id !== $subscription->id
            && in_array($other->status, SubscriptionStatus::blocking(), true)
            && ! $other->isHourly());

        if ($hasOtherCurrent) {
            return __('This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).');
        }

        if (! $loaded->is_active) {
            return __('This subscriber is inactive.');
        }

        // A deleted plan can't be renewed either (D-25); renew() only finds active, not deleted, plans.
        if ($subscription->plan->trashed() || ! $subscription->plan->is_active) {
            return __('This plan is no longer active. Add a new subscription on an active plan once this one ends.');
        }

        // The plan was switched to hours since this period started: a renewal would be hourly (D-36).
        if ($subscription->plan->isHourly()) {
            return __("Hourly subscriptions can't be frozen or renewed. For more time, add a new hourly subscription.");
        }

        $owed = $this->payments->remainingForSubscriber($loaded);

        if (bccomp($owed, '0', 2) > 0) {
            return __('The subscriber still owes :amount. Record the remaining payments before renewing.', [
                'amount' => $this->subscriptions->isolatedAmount($owed),
            ]);
        }

        return null;
    }

    /**
     * The renewal refusal (or null) of each subscription that may be renewed, by id:
     * the active and frozen ones, and the newest expired one that wasn't renewed.
     * Hourly subscriptions are never renewed (D-36), so they never take these places.
     *
     * @return array<int, ?string>
     */
    public function options(Subscriber $loaded): array
    {
        $candidates = $loaded->subscriptions->filter(fn (Subscription $subscription): bool => ! $subscription->isHourly()
            && in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Frozen], true));

        $renewedIds = $loaded->subscriptions
            ->filter(fn (Subscription $subscription): bool => $subscription->previous_subscription_id !== null && $subscription->status !== SubscriptionStatus::Cancelled)
            ->map(fn (Subscription $subscription): int => (int) $subscription->previous_subscription_id)
            ->all();

        // The subscriptions are loaded newest first.
        $expired = $loaded->subscriptions->first(fn (Subscription $subscription): bool => $subscription->status === SubscriptionStatus::Expired
            && ! $subscription->isHourly()
            && ! in_array($subscription->id, $renewedIds, true));

        if ($expired !== null) {
            $candidates->put($expired->id, $expired);
        }

        return $candidates
            ->mapWithKeys(fn (Subscription $subscription): array => [$subscription->id => $this->refusal($subscription, $loaded)])
            ->all();
    }

    /**
     * Renews a subscription. The subscriber row is locked first, then the subscription row
     * (the order create() uses), so two renewals, or a renewal and a new subscription or a
     * freeze, can't both pass their checks.
     */
    public function renew(Subscription $subscription, ?int $userId = null): Subscription
    {
        $errorBag = 'renew-'.$subscription->id;

        return DB::transaction(function () use ($subscription, $userId, $errorBag): Subscription {
            $subscriber = Subscriber::whereKey($subscription->subscriber_id)->lockForUpdate()->firstOrFail();
            Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            $loaded = $this->subscribers->find($subscriber);
            $current = $loaded->subscriptions->firstOrFail('id', $subscription->id);

            $refusal = $this->refusal($current, $loaded);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['renewal' => $refusal])->errorBag($errorBag);
            }

            $plan = Plan::query()->active()->find($current->plan_id);

            if ($plan === null) {
                throw ValidationException::withMessages([
                    'renewal' => __('This plan is no longer active. Add a new subscription on an active plan once this one ends.'),
                ])->errorBag($errorBag);
            }

            if ($plan->isHourly()) {
                throw ValidationException::withMessages([
                    'renewal' => __("Hourly subscriptions can't be frozen or renewed. For more time, add a new hourly subscription."),
                ])->errorBag($errorBag);
            }

            // An active period whose end date passed before the nightly update renews from today, never a past date.
            $startsOn = $current->status === SubscriptionStatus::Active
                ? $current->ends_on->copy()->addDay()->max(today())
                : today();

            // Its end date passed before the nightly update: expire it now so two periods
            // are never active together.
            if ($current->status === SubscriptionStatus::Active && $current->ends_on->lt(today())) {
                $this->subscriptions->expire($current);
            }

            return $this->subscriptions->startPeriod($loaded, $plan, $startsOn, $current, $userId);
        });
    }
}
