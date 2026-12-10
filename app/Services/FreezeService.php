<?php

namespace App\Services;

use App\Enums\FreezeStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Freezing a subscription (D-03, D-04, D-26). Both end dates of a freeze count; its days
 * are added to the subscription's end date when it ends. Status changes go through
 * SubscriptionService; the daily command starts and ends planned freezes.
 */
class FreezeService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriberService $subscribers,
    ) {}

    /**
     * Why this subscription can't be frozen now, or null when it can.
     * Works on the data loaded by SubscriberService::find().
     */
    public function refusal(Subscription $subscription, Subscriber $loaded): ?string
    {
        if ($subscription->isHourly()) {
            return __("Hourly subscriptions can't be frozen or renewed. For more time, add a new hourly subscription.");
        }

        if ($subscription->status !== SubscriptionStatus::Active) {
            return __('Only an active subscription can be frozen.');
        }

        if (! $loaded->is_active) {
            return __('This subscriber is inactive.');
        }

        if ($subscription->max_freeze_days_snapshot === 0) {
            return __("This subscription's plan doesn't allow freezing.");
        }

        if ($subscription->freezeDaysLeft() === 0) {
            return __('All freeze days of this subscription are used.');
        }

        $hasRenewal = $loaded->subscriptions->contains(fn (Subscription $other): bool => (int) $other->previous_subscription_id === $subscription->id
            && in_array($other->status, SubscriptionStatus::blocking(), true));

        if ($hasRenewal) {
            return __("This subscription has a renewal, so it can't be frozen.");
        }

        return null;
    }

    /**
     * The freeze refusal (or null) of each active subscription, by subscription id.
     *
     * @return array<int, ?string>
     */
    public function options(Subscriber $loaded): array
    {
        return $loaded->subscriptions
            ->filter(fn (Subscription $subscription): bool => $subscription->status === SubscriptionStatus::Active && ! $subscription->isHourly())
            ->mapWithKeys(fn (Subscription $subscription): array => [$subscription->id => $this->refusal($subscription, $loaded)])
            ->all();
    }

    /**
     * Records a freeze. It starts at once when it starts today, otherwise it is planned
     * and the daily command starts it. The subscription row is locked so two requests
     * can't both fit in the same freeze days, or race a renewal.
     *
     * @param  array<string, mixed>  $data  starts_on, ends_on (Y-m-d), reason
     */
    public function freeze(Subscription $subscription, array $data, ?int $userId = null): SubscriptionFreeze
    {
        $errorBag = 'freeze-'.$subscription->id;

        return DB::transaction(function () use ($subscription, $data, $userId, $errorBag): SubscriptionFreeze {
            $locked = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $loaded = $this->subscribers->find(Subscriber::findOrFail($locked->subscriber_id));
            $current = $loaded->subscriptions->firstOrFail('id', $locked->id);

            $refusal = $this->refusal($current, $loaded);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['freeze' => $refusal])->errorBag($errorBag);
            }

            $today = today();
            $startsOn = Carbon::createFromFormat('!Y-m-d', $data['starts_on']);
            $endsOn = Carbon::createFromFormat('!Y-m-d', $data['ends_on']);

            if ($startsOn->lt($today)) {
                throw ValidationException::withMessages([
                    'starts_on' => __('The freeze must start today or later.'),
                ])->errorBag($errorBag);
            }

            if ($endsOn->lt($startsOn)) {
                throw ValidationException::withMessages([
                    'ends_on' => __("The freeze can't end before it starts."),
                ])->errorBag($errorBag);
            }

            if ($endsOn->gt($current->ends_on)) {
                throw ValidationException::withMessages([
                    'ends_on' => __("The freeze must end on or before the subscription's end date (:date).", ['date' => $current->ends_on->format('Y-m-d')]),
                ])->errorBag($errorBag);
            }

            $overlaps = $current->freezes->contains(fn (SubscriptionFreeze $other): bool => in_array($other->status, FreezeStatus::open(), true)
                && $other->starts_on->lte($endsOn)
                && $other->ends_on->gte($startsOn));

            if ($overlaps) {
                throw ValidationException::withMessages([
                    'starts_on' => __('This freeze overlaps another freeze of this subscription.'),
                ])->errorBag($errorBag);
            }

            $freeze = new SubscriptionFreeze;
            $freeze->subscription_id = $current->id;
            $freeze->starts_on = $startsOn;
            $freeze->ends_on = $endsOn;
            $freeze->days = $freeze->plannedDays();

            $left = $current->freezeDaysLeft();

            if ($freeze->days > $left) {
                throw ValidationException::withMessages([
                    'ends_on' => __('Only :left of :max freeze days are left.', ['left' => $left, 'max' => $current->max_freeze_days_snapshot]),
                ])->errorBag($errorBag);
            }

            $freeze->status = $startsOn->eq($today) ? FreezeStatus::Running : FreezeStatus::Planned;
            $freeze->reason = $data['reason'] ?? null;
            $freeze->performed_by = $userId ?? Auth::id();
            $freeze->save();

            if ($freeze->status === FreezeStatus::Running) {
                $this->subscriptions->freeze($current);
            }

            return $freeze;
        });
    }

    /**
     * Cancels a planned freeze (0 days, nothing else changes), or ends a running one early:
     * unfreezing on day X counts the days before X, and the subscription is active again on X.
     */
    public function unfreeze(SubscriptionFreeze $freeze, ?int $userId = null): SubscriptionFreeze
    {
        $errorBag = 'unfreeze-'.$freeze->id;

        return DB::transaction(function () use ($freeze, $userId, $errorBag): SubscriptionFreeze {
            $locked = Subscription::whereKey($freeze->subscription_id)->lockForUpdate()->firstOrFail();
            $freeze = SubscriptionFreeze::whereKey($freeze->id)->firstOrFail();
            $freeze->setRelation('subscription', $locked);

            $today = today();
            $userId ??= Auth::id();

            if ($freeze->status === FreezeStatus::Planned) {
                $attributes = [
                    'status' => FreezeStatus::Cancelled->value,
                    'days' => 0,
                    'unfrozen_on' => $today,
                    'unfrozen_by' => $userId,
                ];

                $updated = SubscriptionFreeze::whereKey($freeze->id)
                    ->where('status', FreezeStatus::Planned->value)
                    ->update($attributes);

                if ($updated === 1) {
                    $freeze->forceFill($attributes)->syncOriginal();

                    return $freeze;
                }
            } elseif ($freeze->status === FreezeStatus::Running && $locked->status === SubscriptionStatus::Frozen) {
                $days = min((int) $freeze->starts_on->diffInDays($today), $freeze->plannedDays());

                if ($this->subscriptions->endFreeze($locked, $freeze, $days, $today, $userId)) {
                    return $freeze;
                }
            }

            throw ValidationException::withMessages([
                'freeze' => __('This freeze has already ended or been cancelled.'),
            ])->errorBag($errorBag);
        });
    }
}
