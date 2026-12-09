<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hours bundles: recording and removing the time a member used.
 */
class SubscriptionUsageService
{
    /**
     * The subscriber's current hours-bundle subscription with its usage, or null.
     * Expects the subscriptions loaded by SubscriberService::find().
     */
    public function currentBundle(Subscriber $subscriber): ?Subscription
    {
        $bundles = $subscriber->subscriptions
            ->filter(fn (Subscription $subscription): bool => $subscription->isHourBundle() && $subscription->status->isCurrent());

        // The running bundle comes first: a renewal awaiting payment or scheduled starts later.
        $subscription = $bundles->first(fn (Subscription $subscription): bool => in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Frozen], true))
            ?? $bundles->first();

        // The page already has the subscriber; reuse it for canRecordUsage().
        $subscription?->setRelation('subscriber', $subscriber);

        return $subscription?->load([
            'usages' => fn (HasMany $query) => $query
                ->select(['id', 'subscription_id', 'used_on', 'minutes', 'created_by'])
                ->with('creator:id,name')
                ->orderByDesc('used_on')
                ->orderByDesc('id'),
        ]);
    }

    /**
     * Records time used. The subscription row is locked so two simultaneous entries
     * can't both fit in the same remaining balance.
     *
     * @param  array<string, mixed>  $data  used_on (Y-m-d), hours, minutes
     */
    public function record(Subscription $subscription, array $data, ?int $userId = null): SubscriptionUsage
    {
        return DB::transaction(function () use ($subscription, $data, $userId): SubscriptionUsage {
            $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->first();

            if ($subscription === null || ! $subscription->isHourBundle()) {
                throw ValidationException::withMessages([
                    'usage' => __('This subscription has no hours to record.'),
                ]);
            }

            if (! $subscription->subscriber()->value('is_active')) {
                throw ValidationException::withMessages([
                    'usage' => __("Hours can't be recorded for an inactive subscriber."),
                ]);
            }

            if ($subscription->status !== SubscriptionStatus::Active) {
                throw ValidationException::withMessages([
                    'usage' => __('Hours can be recorded only on an active subscription.'),
                ]);
            }

            $usedOn = Carbon::createFromFormat('!Y-m-d', $data['used_on']);

            if ($usedOn->lt($subscription->starts_on) || $usedOn->gt(today()) || $usedOn->gt($subscription->ends_on)) {
                throw ValidationException::withMessages([
                    'used_on' => __('The date must be within the subscription and not in the future.'),
                ]);
            }

            // StoreSubscriptionUsageRequest already refuses a total of 0.
            $minutes = (int) $data['hours'] * 60 + (int) $data['minutes'];

            $remaining = $subscription->included_minutes_snapshot - (int) $subscription->usages()->sum('minutes');

            if ($minutes > $remaining) {
                throw ValidationException::withMessages([
                    'minutes' => __('That is more than the time left on this subscription.'),
                ]);
            }

            $usage = new SubscriptionUsage;
            $usage->subscription_id = $subscription->id;
            $usage->used_on = $usedOn;
            $usage->minutes = $minutes;
            $usage->created_by = $userId ?? Auth::id();
            $usage->save();

            return $usage;
        });
    }

    /**
     * Removes a wrong entry; its time goes back to the balance. The row is kept
     * (soft delete) with who deleted it, as an audit trail.
     * Returns the subscriber id, for the redirect.
     */
    public function delete(SubscriptionUsage $usage, ?int $userId = null): int
    {
        $subscriberId = (int) $usage->subscription()->value('subscriber_id');

        // SoftDeletes writes only deleted_at, so deleted_by is saved first, in the same transaction.
        DB::transaction(function () use ($usage, $userId): void {
            $usage->deleted_by = $userId ?? Auth::id();
            $usage->save();
            $usage->delete();
        });

        return $subscriberId;
    }
}
