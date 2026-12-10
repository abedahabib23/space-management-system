<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriberService
{
    public const PER_PAGE = 30;

    public function __construct(private readonly SubscriptionService $subscriptionService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;

        return Subscriber::query()
            ->select(['id', 'full_name', 'phone', 'email', 'is_active'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $normalized = Subscriber::normalizePhone($search);

                $query->where(function (Builder $query) use ($search, $normalized): void {
                    $query->whereRaw(
                        "lower(full_name) like ? escape '!'",
                        ['%'.$this->escapeLike(mb_strtolower($search)).'%']
                    );

                    if (preg_match('/^\+?[0-9]+$/', $normalized) === 1) {
                        $query->orWhere('phone', 'like', '%'.$normalized.'%');
                    }
                });
            })
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when($status === 'deleted', fn (Builder $query) => $query->onlyTrashed()->addSelect('deleted_at'))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function find(Subscriber $subscriber): Subscriber
    {
        return $subscriber->load([
            'subscriptions' => fn (HasMany $query) => $query
                ->select(['id', 'subscriber_id', 'plan_id', 'previous_subscription_id', 'starts_on', 'ends_on', 'price_snapshot', 'max_freeze_days_snapshot', 'status', 'created_at', 'duration_unit_snapshot', 'duration_hours_snapshot', 'starts_at', 'ends_at'])
                ->with([
                    'plan:id,name,is_active,duration_unit,deleted_at',
                    'freezes' => fn (HasMany $query) => $query
                        ->select(['id', 'subscription_id', 'starts_on', 'ends_on', 'days', 'status', 'reason', 'performed_by', 'unfrozen_on', 'unfrozen_by'])
                        ->with(['performer:id,name', 'unfrozenBy:id,name'])
                        ->orderBy('starts_on')
                        ->orderBy('id'),
                ])
                ->withSum(['payments as paid_sum' => fn (Builder $query) => $query->where('status', PaymentStatus::Confirmed->value)], 'amount')
                ->orderByDesc('starts_on')
                ->orderByDesc('id'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Subscriber
    {
        $subscriber = new Subscriber($data);
        $subscriber->is_active = true;
        $subscriber->save();

        return $subscriber;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Subscriber $subscriber, array $data): Subscriber
    {
        $subscriber->update($data);

        return $subscriber;
    }

    public function activate(Subscriber $subscriber): void
    {
        $subscriber->is_active = true;
        $subscriber->save();
    }

    public function deactivate(Subscriber $subscriber): void
    {
        $subscriber->is_active = false;
        $subscriber->save();
    }

    /**
     * Why this subscriber can't be deleted now, or null when they can: a current subscription
     * of any unit, or money still owed. Works on the subscriptions already loaded;
     * delete() repeats the checks under a row lock.
     */
    public function deleteRefusal(Subscriber $loaded, string $owed): ?string
    {
        $hasCurrent = $loaded->subscriptions->contains(fn (Subscription $subscription): bool => in_array($subscription->status, SubscriptionStatus::blocking(), true));

        if ($hasCurrent) {
            return __("This subscriber has a current subscription (awaiting payment, scheduled, active or frozen), so they can't be deleted.");
        }

        if (bccomp($owed, '0', 2) > 0) {
            return __("The subscriber still owes :amount, so they can't be deleted. Record the remaining payments first.", [
                'amount' => $this->subscriptionService->isolatedAmount($owed),
            ]);
        }

        return null;
    }

    /**
     * Soft deletes the subscriber with their subscriptions, payments and freezes, so their
     * records leave every list and total; restore() brings them all back. Nothing else ever
     * soft deletes those rows. The subscriber row is locked (the order create(), renew() and
     * the payment services use), so a payment or a new subscription can't slip in meanwhile.
     */
    public function delete(Subscriber $subscriber, int $userId): void
    {
        DB::transaction(function () use ($subscriber, $userId): void {
            $locked = Subscriber::whereKey($subscriber->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw ValidationException::withMessages([
                    'subscriber' => __('This subscriber was already deleted.'),
                ]);
            }

            $locked->load('subscriptions:id,subscriber_id,status');
            $refusal = $this->deleteRefusal($locked, $this->subscriptionService->owedBy($locked));

            if ($refusal !== null) {
                throw ValidationException::withMessages(['subscriber' => $refusal]);
            }

            $subscriptionIds = $locked->subscriptions->modelKeys();

            SubscriptionFreeze::whereIn('subscription_id', $subscriptionIds)->delete();
            Payment::whereIn('subscription_id', $subscriptionIds)->delete();
            Subscription::whereKey($subscriptionIds)->delete();

            $locked->deleted_by = $userId;
            $locked->save();
            $locked->delete();
        });
    }

    public function restore(Subscriber $subscriber): void
    {
        DB::transaction(function () use ($subscriber): void {
            $subscriptionIds = Subscription::onlyTrashed()->where('subscriber_id', $subscriber->id)->pluck('id');

            SubscriptionFreeze::onlyTrashed()->whereIn('subscription_id', $subscriptionIds)->restore();
            Payment::onlyTrashed()->whereIn('subscription_id', $subscriptionIds)->restore();
            Subscription::onlyTrashed()->whereKey($subscriptionIds)->restore();

            $subscriber->deleted_by = null;
            $subscriber->restore();
        });
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
