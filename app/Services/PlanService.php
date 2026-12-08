<?php

namespace App\Services;

use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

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
            ->select(['id', 'name', 'price', 'duration_days', 'max_freeze_days', 'features', 'is_active'])
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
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
