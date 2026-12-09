<?php

namespace App\Services;

use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PlanService
{
    public const PER_PAGE = 30;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $status = $filters['status'] ?? null;

        return Plan::query()
            ->select(['id', 'name', 'price', 'duration_days', 'included_hours', 'max_freeze_days', 'features', 'is_active'])
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * The active plans offered when adding a subscription.
     *
     * @return Collection<int, Plan>
     */
    public function activeOptions(): Collection
    {
        return Plan::query()
            ->active()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'price', 'duration_days', 'included_hours']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Plan
    {
        $plan = new Plan($data);
        $plan->is_active = true;
        $plan->save();

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Plan $plan, array $data): Plan
    {
        $plan->update($data);

        return $plan;
    }

    public function activate(Plan $plan): void
    {
        $plan->is_active = true;
        $plan->save();
    }

    public function deactivate(Plan $plan): void
    {
        $plan->is_active = false;
        $plan->save();
    }
}
