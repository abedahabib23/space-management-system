<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Subscriber;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriberService
{
    public const PER_PAGE = 30;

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
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function find(Subscriber $subscriber): Subscriber
    {
        return $subscriber->load([
            'subscriptions' => fn (HasMany $query) => $query
                ->select(['id', 'subscriber_id', 'plan_id', 'previous_subscription_id', 'starts_on', 'ends_on', 'price_snapshot', 'max_freeze_days_snapshot', 'included_minutes_snapshot', 'status', 'created_at'])
                ->with([
                    'plan:id,name,is_active',
                    'freezes' => fn (HasMany $query) => $query
                        ->select(['id', 'subscription_id', 'starts_on', 'ends_on', 'days', 'status', 'reason', 'performed_by', 'unfrozen_on', 'unfrozen_by'])
                        ->with(['performer:id,name', 'unfrozenBy:id,name'])
                        ->orderBy('starts_on')
                        ->orderBy('id'),
                ])
                ->withSum('usages', 'minutes')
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

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
