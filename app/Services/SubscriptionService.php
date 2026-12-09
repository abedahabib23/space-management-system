<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dates in where clauses are always bound as Carbon values (today(), today()->addDays()),
 * never as 'Y-m-d' strings or CURRENT_DATE: date casts store 'Y-m-d H:i:s' on SQLite,
 * so a plain-date string would miss the boundary days there.
 */
class SubscriptionService
{
    public const PER_PAGE = 30;

    public const NEAR_EXPIRY_DAYS = 7;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $query = Subscription::query()
            ->select(['id', 'subscriber_id', 'plan_id', 'starts_on', 'ends_on', 'price_snapshot', 'status'])
            ->with(['subscriber:id,full_name,phone', 'plan:id,name']);

        if (($filters['view'] ?? null) === 'expired') {
            $query->where('status', SubscriptionStatus::Expired->value)
                ->orderByDesc('ends_on')
                ->orderByDesc('id');
        } elseif (($filters['view'] ?? null) === 'balance') {
            // Still owed (D-22): the price is above the confirmed payments. The sum is rounded
            // so a float sum on SQLite compares like the numeric sum on PostgreSQL.
            $query->where('status', '!=', SubscriptionStatus::Cancelled->value)
                ->where('price_snapshot', '>', fn (QueryBuilder $query) => $query
                    ->selectRaw('round(coalesce(sum(amount), 0), 2)')
                    ->from('payments')
                    ->whereColumn('payments.subscription_id', 'subscriptions.id')
                    ->where('payments.status', PaymentStatus::Confirmed->value))
                ->withSum(['payments as paid_sum' => fn (Builder $query) => $query->where('status', PaymentStatus::Confirmed->value)], 'amount')
                ->orderBy('starts_on')
                ->orderBy('id');
        } else {
            $query->where('status', SubscriptionStatus::Active->value)
                ->whereBetween('ends_on', [today(), today()->addDays(self::NEAR_EXPIRY_DAYS)])
                ->orderBy('ends_on')
                ->orderBy('id');
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Creates a subscription awaiting payment. The subscriber row is locked so two
     * simultaneous requests can't both pass the one-open-subscription check (D-06).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Subscriber $subscriber, array $data, ?int $userId = null): Subscription
    {
        return DB::transaction(function () use ($subscriber, $data, $userId): Subscription {
            $subscriber = Subscriber::whereKey($subscriber->id)->lockForUpdate()->first();

            if ($subscriber === null || ! $subscriber->is_active) {
                throw ValidationException::withMessages([
                    'subscription' => __('This subscriber is inactive.'),
                ]);
            }

            $plan = Plan::query()->active()->find($data['plan_id']);

            if ($plan === null) {
                throw ValidationException::withMessages([
                    'plan_id' => __('This plan is not active.'),
                ]);
            }

            $startsOn = Carbon::createFromFormat('!Y-m-d', $data['starts_on']);

            if ($startsOn->lt(today())) {
                throw ValidationException::withMessages([
                    'starts_on' => __('The start date must be today or later.'),
                ]);
            }

            if ($this->hasOpenSubscription($subscriber)) {
                throw ValidationException::withMessages([
                    'subscription' => __('This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).'),
                ]);
            }

            $subscription = new Subscription;
            $subscription->subscriber_id = $subscriber->id;
            $subscription->plan_id = $plan->id;
            $subscription->starts_on = $startsOn;
            $subscription->ends_on = $startsOn->copy()->addDays($plan->duration_days - 1);
            $subscription->price_snapshot = $plan->price;
            $subscription->duration_days_snapshot = $plan->duration_days;
            $subscription->max_freeze_days_snapshot = $plan->max_freeze_days;
            $subscription->included_minutes_snapshot = $plan->isHourBundle() ? $plan->included_hours * 60 : null;
            $subscription->status = SubscriptionStatus::PendingPayment;
            $subscription->created_by = $userId ?? Auth::id();
            $subscription->save();

            // A free plan owes nothing, so there is no payment to activate it: it is
            // treated as fully paid at once (owner decision, 2026-12-09).
            if (bccomp((string) $subscription->price_snapshot, '0', 2) === 0) {
                $this->markFullyPaid($subscription);
            }

            return $subscription;
        });
    }

    /**
     * Whether staff may start a new subscription for this subscriber (active, and no
     * current subscription — D-06). create() repeats the check under a row lock.
     */
    public function canCreateFor(Subscriber $subscriber): bool
    {
        return $subscriber->is_active && ! $this->hasOpenSubscription($subscriber);
    }

    public function markFullyPaid(Subscription $subscription): void
    {
        $to = $subscription->starts_on->lte(today())
            ? SubscriptionStatus::Active
            : SubscriptionStatus::Scheduled;

        $this->transition(
            $subscription,
            [SubscriptionStatus::PendingPayment],
            $to,
            __('Only a subscription awaiting payment can be marked as paid.')
        );
    }

    public function cancel(Subscription $subscription): void
    {
        $this->transition(
            $subscription,
            array_values(array_filter(SubscriptionStatus::cases(), fn (SubscriptionStatus $status): bool => $status->isCancellable())),
            SubscriptionStatus::Cancelled,
            __('This subscription can no longer be cancelled.')
        );
    }

    public function activateDue(): int
    {
        return Subscription::query()
            ->where('status', SubscriptionStatus::Scheduled->value)
            ->where('starts_on', '<=', today())
            ->update(['status' => SubscriptionStatus::Active->value]);
    }

    public function expireEnded(): int
    {
        return Subscription::query()
            ->where('status', SubscriptionStatus::Active->value)
            ->where('ends_on', '<', today())
            ->update(['status' => SubscriptionStatus::Expired->value]);
    }

    /**
     * Activation runs first, so a scheduled subscription whose end date has also passed
     * ends up expired in the same run.
     *
     * @return array{activated: int, expired: int}
     */
    public function updateStatuses(): array
    {
        $activated = $this->activateDue();
        $expired = $this->expireEnded();

        return ['activated' => $activated, 'expired' => $expired];
    }

    /**
     * Changes the status only if it is still one of $from, in a single conditional
     * update, so a concurrent change can't be overwritten.
     *
     * @param  array<int, SubscriptionStatus>  $from
     */
    private function transition(Subscription $subscription, array $from, SubscriptionStatus $to, string $refusal): void
    {
        $updated = Subscription::whereKey($subscription->id)
            ->whereIn('status', $this->values($from))
            ->update(['status' => $to->value]);

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'subscription' => $refusal,
            ]);
        }

        $subscription->status = $to;
        $subscription->syncOriginalAttribute('status');
    }

    private function hasOpenSubscription(Subscriber $subscriber): bool
    {
        return $subscriber->subscriptions()
            ->whereIn('status', $this->values(SubscriptionStatus::blocking()))
            ->exists();
    }

    /**
     * @param  array<int, SubscriptionStatus>  $statuses
     * @return array<int, string>
     */
    private function values(array $statuses): array
    {
        return array_map(fn (SubscriptionStatus $status): string => $status->value, $statuses);
    }
}
