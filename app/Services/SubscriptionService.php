<?php

namespace App\Services;

use App\Enums\FreezeStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlanDurationUnit;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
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
            ->select(['id', 'subscriber_id', 'plan_id', 'starts_on', 'ends_on', 'price_snapshot', 'status', 'duration_unit_snapshot', 'duration_hours_snapshot', 'starts_at', 'ends_at'])
            ->with(['subscriber:id,full_name,phone', 'plan:id,name']);

        $view = $filters['view'] ?? null;

        // The plain status tabs (D-30): one status, ordered by the date that matters for it.
        $statusTabs = [
            'pending_payment' => [SubscriptionStatus::PendingPayment, 'starts_on'],
            'active' => [SubscriptionStatus::Active, 'ends_on'],
            'frozen' => [SubscriptionStatus::Frozen, 'ends_on'],
        ];

        if (isset($statusTabs[$view])) {
            [$status, $orderColumn] = $statusTabs[$view];
            $query->where('status', $status->value)
                ->orderBy($orderColumn)
                ->orderBy('id');
        } elseif ($view === 'expired') {
            $query->where('status', SubscriptionStatus::Expired->value)
                ->orderByDesc('ends_on')
                ->orderByDesc('id');
        } elseif ($view === 'balance') {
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
            $this->whereNearExpiry($query)
                ->orderBy('ends_on')
                ->orderBy('id');
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function countNearExpiry(): int
    {
        return $this->whereNearExpiry(Subscription::query())->count();
    }

    /**
     * Creates a subscription awaiting payment. The subscriber row is locked so two
     * simultaneous requests can't both pass the one-open-subscription check (D-06)
     * or the no-overlap check of hourly subscriptions (D-35).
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

            $startsAt = null;

            if ($plan->isHourly()) {
                $startsAt = $this->hourlyStart($subscriber, $plan, $startsOn, $data['start_time'] ?? null);
            } elseif ($this->hasOpenSubscription($subscriber)) {
                throw ValidationException::withMessages([
                    'subscription' => __('This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).'),
                ]);
            }

            // BR-06 applies to a new subscription too (owner, 2026-12-09), checked under the subscriber lock.
            $owed = $this->owedBy($subscriber);

            if (bccomp($owed, '0', 2) > 0) {
                throw ValidationException::withMessages([
                    'subscription' => $this->owedRefusal($owed),
                ]);
            }

            return $this->startPeriod($subscriber, $plan, $startsOn, null, $userId, $startsAt);
        });
    }

    /**
     * The start of a new hourly subscription (D-34, D-35): its period must not be over
     * already, must end by midnight of its day, and must not overlap another hourly
     * subscription of the subscriber that isn't cancelled. The caller holds the subscriber lock.
     */
    private function hourlyStart(Subscriber $subscriber, Plan $plan, Carbon $startsOn, ?string $startTime): Carbon
    {
        if ($startTime === null || $startTime === '') {
            throw ValidationException::withMessages([
                'start_time' => __('Choose a start time for an hourly plan.'),
            ]);
        }

        $startsAt = Carbon::createFromFormat('!Y-m-d H:i', $startsOn->format('Y-m-d').' '.$startTime, config('app.timezone'));

        // On the spring clock change a time like 02:30 doesn't exist and PHP moves it an hour on (GOTCHA-006).
        if ($startsAt->format('H:i') !== $startTime) {
            throw ValidationException::withMessages([
                'start_time' => __("That start time doesn't exist on this day because of the clock change. Choose another time."),
            ]);
        }
        $endsAt = $startsAt->copy()->addHours($plan->duration_hours);

        if ($endsAt->lte(now())) {
            throw ValidationException::withMessages([
                'start_time' => __('This period would already be over. Choose a later start time.'),
            ]);
        }

        if ($endsAt->gt($startsOn->copy()->addDay())) {
            throw ValidationException::withMessages([
                'start_time' => __('An hourly subscription must end by midnight of its start day.'),
            ]);
        }

        $overlaps = $subscriber->subscriptions()
            ->where('duration_unit_snapshot', PlanDurationUnit::Hours->value)
            ->where('status', '!=', SubscriptionStatus::Cancelled->value)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages([
                'start_time' => __('This subscriber already has an hourly subscription at this time.'),
            ]);
        }

        return $startsAt;
    }

    /**
     * Saves a new period awaiting payment, with the plan's current terms copied as snapshots.
     * Used by create() and by RenewalService (with the period it renews); the callers run
     * their checks and hold the row locks. $startsAt is the start of an hourly period.
     */
    public function startPeriod(Subscriber $subscriber, Plan $plan, Carbon $startsOn, ?Subscription $previous = null, ?int $userId = null, ?Carbon $startsAt = null): Subscription
    {
        $subscription = new Subscription;
        $subscription->subscriber_id = $subscriber->id;
        $subscription->plan_id = $plan->id;
        $subscription->previous_subscription_id = $previous?->id;
        $subscription->starts_on = $startsOn;
        $subscription->ends_on = $startsOn->copy()->addDays($plan->duration_days - 1);
        $subscription->price_snapshot = $plan->price;
        $subscription->duration_days_snapshot = $plan->duration_days;
        $subscription->max_freeze_days_snapshot = $plan->max_freeze_days;
        $subscription->duration_unit_snapshot = $plan->duration_unit ?? PlanDurationUnit::Days;

        if ($plan->isHourly()) {
            $subscription->duration_hours_snapshot = $plan->duration_hours;
            $subscription->starts_at = $startsAt;
            $subscription->ends_at = $startsAt->copy()->addHours($plan->duration_hours);
        }

        $subscription->status = SubscriptionStatus::PendingPayment;
        $subscription->created_by = $userId ?? Auth::id();
        $subscription->save();

        // A free plan owes nothing, so there is no payment to activate it: it is
        // treated as fully paid at once (owner decision, 2026-12-09).
        if (bccomp((string) $subscription->price_snapshot, '0', 2) === 0) {
            $this->markFullyPaid($subscription);
        }

        return $subscription;
    }

    /**
     * Why staff can't start a new subscription for this subscriber now, or null when they can:
     * inactive subscriber, a current day-based subscription (D-06) when no hourly plan is
     * offered (D-35), or money still owed (BR-06). create() repeats the checks under a row lock.
     * $owed may be passed when already known.
     */
    public function createRefusal(Subscriber $subscriber, ?string $owed = null): ?string
    {
        if (! $subscriber->is_active) {
            return __('This subscriber is inactive.');
        }

        if ($this->hasOpenSubscription($subscriber) && ! Plan::query()->active()->where('duration_unit', PlanDurationUnit::Hours->value)->exists()) {
            return __('This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).');
        }

        $owed ??= $this->owedBy($subscriber);

        return bccomp($owed, '0', 2) > 0 ? $this->owedRefusal($owed) : null;
    }

    public function canCreateFor(Subscriber $subscriber): bool
    {
        return $this->createRefusal($subscriber) === null;
    }

    /**
     * Whether a current day-based subscription stops a new day-based one (D-06), so only
     * hourly plans can be added now (D-35).
     */
    public function blocksDayPlans(Subscriber $subscriber): bool
    {
        return $this->hasOpenSubscription($subscriber);
    }

    /**
     * What the subscriber still owes over all subscriptions that aren't cancelled, read fresh
     * from the database (PaymentService::remainingForSubscriber() works on loaded data).
     */
    public function owedBy(Subscriber $subscriber): string
    {
        return $subscriber->subscriptions()
            ->select(['id', 'price_snapshot', 'status'])
            ->where('status', '!=', SubscriptionStatus::Cancelled->value)
            ->withSum(['payments as paid_sum' => fn (Builder $query) => $query->where('status', PaymentStatus::Confirmed->value)], 'amount')
            ->get()
            ->reduce(fn (string $total, Subscription $subscription): string => bcadd($total, $subscription->remainingAmount(), 2), '0.00');
    }

    /**
     * What is still owed over all subscriptions that aren't cancelled, in one query.
     * Must stay in step with the 'balance' branch of paginate() (same status filter,
     * confirmed payments only, the paid sum rounded to cents before comparing).
     */
    public function totalOwed(): string
    {
        $paid = Payment::query()->toBase()
            ->where('status', PaymentStatus::Confirmed->value)
            ->groupBy('subscription_id')
            ->selectRaw('subscription_id, sum(amount) as paid_sum');

        $owed = Subscription::query()->toBase()
            ->leftJoinSub($paid, 'paid', 'paid.subscription_id', '=', 'subscriptions.id')
            ->where('subscriptions.status', '!=', SubscriptionStatus::Cancelled->value)
            ->selectRaw('sum(case when subscriptions.price_snapshot > round(coalesce(paid.paid_sum, 0), 2) then subscriptions.price_snapshot - round(coalesce(paid.paid_sum, 0), 2) else 0 end) as owed')
            ->value('owed');

        return Payment::money($owed);
    }

    /**
     * The amount with its currency, isolated so they keep their order in Arabic text.
     */
    public function isolatedAmount(string $amount): string
    {
        return "\u{2066}".$amount.' '.config('app.currency')."\u{2069}";
    }

    /**
     * A renewal fully paid after its planned start starts on the payment day instead, and its
     * end moves by the same days, so no paid day is lost (owner, 2026-12-09).
     * An hourly subscription keeps its hours (D-34): it is scheduled, active, or already
     * expired when paid after its end time (the payment stays recorded).
     */
    public function markFullyPaid(Subscription $subscription): void
    {
        if ($subscription->isHourly()) {
            $now = now();

            $this->transition(
                $subscription,
                [SubscriptionStatus::PendingPayment],
                match (true) {
                    $subscription->ends_at->lte($now) => SubscriptionStatus::Expired,
                    $subscription->starts_at->lte($now) => SubscriptionStatus::Active,
                    default => SubscriptionStatus::Scheduled,
                },
                __('Only a subscription awaiting payment can be marked as paid.')
            );

            return;
        }

        $today = today();
        $attributes = [];

        if ($subscription->previous_subscription_id !== null && $subscription->starts_on->lt($today)) {
            $late = (int) $subscription->starts_on->diffInDays($today);
            $attributes = [
                'starts_on' => $today,
                'ends_on' => $subscription->ends_on->copy()->addDays($late),
            ];
        }

        $to = ($attributes['starts_on'] ?? $subscription->starts_on)->lte($today)
            ? SubscriptionStatus::Active
            : SubscriptionStatus::Scheduled;

        $this->transition(
            $subscription,
            [SubscriptionStatus::PendingPayment],
            $to,
            __('Only a subscription awaiting payment can be marked as paid.'),
            $attributes
        );

        // A renewal that starts now: the period it renews ended, even if the nightly update
        // hasn't expired it yet, so two periods are never active together.
        if ($to === SubscriptionStatus::Active && $subscription->previous_subscription_id !== null) {
            Subscription::whereKey($subscription->previous_subscription_id)
                ->where('status', SubscriptionStatus::Active->value)
                ->where('ends_on', '<', $today)
                ->update(['status' => SubscriptionStatus::Expired->value]);
        }
    }

    /**
     * Cancels a subscription and closes its open freezes in the same transaction, so none
     * stays planned or running forever: a planned one is cancelled (0 days), a running one
     * ends today with the days before today (D-03). The end date doesn't move.
     */
    public function cancel(Subscription $subscription, ?int $userId = null): void
    {
        DB::transaction(function () use ($subscription, $userId): void {
            Subscription::whereKey($subscription->id)->lockForUpdate()->first();

            $this->transition(
                $subscription,
                array_values(array_filter(SubscriptionStatus::cases(), fn (SubscriptionStatus $status): bool => $status->isCancellable())),
                SubscriptionStatus::Cancelled,
                __('This subscription can no longer be cancelled.')
            );

            $today = today();
            $userId ??= Auth::id();

            foreach ($subscription->freezes()->whereIn('status', array_map(fn (FreezeStatus $status): string => $status->value, FreezeStatus::open()))->get() as $freeze) {
                $running = $freeze->status === FreezeStatus::Running;

                SubscriptionFreeze::whereKey($freeze->id)
                    ->where('status', $freeze->status->value)
                    ->update([
                        'status' => $running ? FreezeStatus::Ended->value : FreezeStatus::Cancelled->value,
                        'days' => $running ? min((int) $freeze->starts_on->diffInDays($today), $freeze->plannedDays()) : 0,
                        'unfrozen_on' => $today,
                        'unfrozen_by' => $userId,
                    ]);
            }
        });
    }

    /**
     * Expires one active period whose end date has passed (used by renewal before the
     * nightly update has run, so two periods are never active together).
     */
    public function expire(Subscription $subscription): void
    {
        $this->transition(
            $subscription,
            [SubscriptionStatus::Active],
            SubscriptionStatus::Expired,
            __('Only an active subscription can expire.')
        );
    }

    private function owedRefusal(string $owed): string
    {
        return __('The subscriber still owes :amount. Record the remaining payments before adding a subscription.', [
            'amount' => $this->isolatedAmount($owed),
        ]);
    }

    public function freeze(Subscription $subscription): void
    {
        $this->transition(
            $subscription,
            [SubscriptionStatus::Active],
            SubscriptionStatus::Frozen,
            __('Only an active subscription can be frozen.')
        );
    }

    /**
     * Ends a running freeze and moves the end date by the days it counted (D-03).
     * The caller holds the subscription row lock. Returns false, with nothing changed,
     * when the freeze is no longer running.
     */
    public function endFreeze(Subscription $locked, SubscriptionFreeze $freeze, int $days, ?Carbon $unfrozenOn, ?int $unfrozenBy): bool
    {
        $attributes = [
            'status' => FreezeStatus::Ended->value,
            'days' => $days,
            'unfrozen_on' => $unfrozenOn,
            'unfrozen_by' => $unfrozenBy,
        ];

        $updated = SubscriptionFreeze::whereKey($freeze->id)
            ->where('status', FreezeStatus::Running->value)
            ->update($attributes);

        if ($updated === 0) {
            return false;
        }

        $freeze->forceFill($attributes)->syncOriginal();

        $this->transition(
            $locked,
            [SubscriptionStatus::Frozen],
            SubscriptionStatus::Active,
            __('Only a frozen subscription can be unfrozen.'),
            ['ends_on' => $locked->ends_on->copy()->addDays($days)]
        );

        return true;
    }

    /**
     * Starts the planned freezes whose first day has come and ends the running ones whose
     * last day has passed, oldest first, so missed days are caught up. Each subscription
     * runs in its own transaction under a row lock; a subscription that is no longer
     * active or frozen (cancelled, expired) is skipped, never refused.
     *
     * @return array{started: int, ended: int}
     */
    public function applyDueFreezes(): array
    {
        $today = today();

        $subscriptionIds = SubscriptionFreeze::query()
            ->where(fn (Builder $query) => $query
                ->where('status', FreezeStatus::Planned->value)
                ->where('starts_on', '<=', $today))
            ->orWhere(fn (Builder $query) => $query
                ->where('status', FreezeStatus::Running->value)
                ->where('ends_on', '<', $today))
            ->distinct()
            ->pluck('subscription_id');

        $started = 0;
        $ended = 0;

        foreach ($subscriptionIds as $subscriptionId) {
            DB::transaction(function () use ($subscriptionId, $today, &$started, &$ended): void {
                $subscription = Subscription::whereKey($subscriptionId)->lockForUpdate()->first();

                if ($subscription === null) {
                    return;
                }

                $freezes = $subscription->freezes()
                    ->whereIn('status', array_map(fn (FreezeStatus $status): string => $status->value, FreezeStatus::open()))
                    ->where('starts_on', '<=', $today)
                    ->orderBy('starts_on')
                    ->orderBy('id')
                    ->get();

                foreach ($freezes as $freeze) {
                    if ($freeze->status === FreezeStatus::Planned && $subscription->status === SubscriptionStatus::Active) {
                        $updated = SubscriptionFreeze::whereKey($freeze->id)
                            ->where('status', FreezeStatus::Planned->value)
                            ->update(['status' => FreezeStatus::Running->value]);

                        if ($updated === 1) {
                            $freeze->status = FreezeStatus::Running;
                            $freeze->syncOriginalAttribute('status');
                            $this->freeze($subscription);
                            $started++;
                        }
                    }

                    if ($freeze->status === FreezeStatus::Running
                        && $freeze->ends_on->lt($today)
                        && $subscription->status === SubscriptionStatus::Frozen
                        && $this->endFreeze($subscription, $freeze, $freeze->plannedDays(), null, null)) {
                        $ended++;
                    }
                }
            });
        }

        return ['started' => $started, 'ended' => $ended];
    }

    /**
     * Day-based periods start on their start day, hourly ones at their start time.
     */
    public function activateDue(): int
    {
        return Subscription::query()
            ->where('status', SubscriptionStatus::Scheduled->value)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('duration_unit_snapshot', PlanDurationUnit::Days->value)
                    ->where('starts_on', '<=', today()))
                ->orWhere(fn (Builder $query) => $query
                    ->where('duration_unit_snapshot', PlanDurationUnit::Hours->value)
                    ->where('starts_at', '<=', now())))
            ->update(['status' => SubscriptionStatus::Active->value]);
    }

    /**
     * Day-based periods expire the day after their end date, hourly ones at their end time.
     */
    public function expireEnded(): int
    {
        return Subscription::query()
            ->where('status', SubscriptionStatus::Active->value)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('duration_unit_snapshot', PlanDurationUnit::Days->value)
                    ->where('ends_on', '<', today()))
                ->orWhere(fn (Builder $query) => $query
                    ->where('duration_unit_snapshot', PlanDurationUnit::Hours->value)
                    ->where('ends_at', '<=', now())))
            ->update(['status' => SubscriptionStatus::Expired->value]);
    }

    /**
     * Activation runs first, so a scheduled subscription whose end date has also passed
     * ends up expired in the same run. Freezes run before expiry, so expiry sees the end
     * dates that ended freezes moved.
     *
     * @return array{activated: int, started: int, ended: int, expired: int}
     */
    public function updateStatuses(): array
    {
        $activated = $this->activateDue();
        $freezes = $this->applyDueFreezes();
        $expired = $this->expireEnded();

        return ['activated' => $activated, 'started' => $freezes['started'], 'ended' => $freezes['ended'], 'expired' => $expired];
    }

    /**
     * Changes the status only if it is still one of $from, in a single conditional
     * update, so a concurrent change can't be overwritten. $attributes are written
     * in the same update (dates as Carbon values).
     *
     * @param  array<int, SubscriptionStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    private function transition(Subscription $subscription, array $from, SubscriptionStatus $to, string $refusal, array $attributes = []): void
    {
        $updated = Subscription::whereKey($subscription->id)
            ->whereIn('status', $this->values($from))
            ->update(['status' => $to->value] + $attributes);

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'subscription' => $refusal,
            ]);
        }

        $subscription->status = $to;

        foreach ($attributes as $key => $value) {
            $subscription->setAttribute($key, $value);
        }

        $subscription->syncOriginalAttributes(['status', ...array_keys($attributes)]);
    }

    /**
     * Active day-based subscriptions ending today or within NEAR_EXPIRY_DAYS days (dates bound
     * as Carbon). Hourly ones are left out (D-15 is about day-based periods).
     */
    private function whereNearExpiry(Builder $query): Builder
    {
        return $query->where('status', SubscriptionStatus::Active->value)
            ->where('duration_unit_snapshot', PlanDurationUnit::Days->value)
            ->whereBetween('ends_on', [today(), today()->addDays(self::NEAR_EXPIRY_DAYS)]);
    }

    /**
     * A current day-based subscription (D-06). Hourly ones don't count (D-35).
     */
    private function hasOpenSubscription(Subscriber $subscriber): bool
    {
        return $subscriber->subscriptions()
            ->whereIn('status', $this->values(SubscriptionStatus::blocking()))
            ->where('duration_unit_snapshot', PlanDurationUnit::Days->value)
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
