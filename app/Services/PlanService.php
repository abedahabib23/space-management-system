<?php

namespace App\Services;

use App\Enums\PlanDurationUnit;
use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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
            ->select(['id', 'name', 'price', 'duration_unit', 'duration_days', 'duration_hours', 'max_freeze_days', 'features', 'is_active'])
            ->when($status === 'deleted', fn (Builder $query) => $query->onlyTrashed()->addSelect('deleted_at'))
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * The active plans offered when adding a subscription; only the hourly ones when the
     * subscriber's current subscription blocks day-based plans (D-06, D-35).
     *
     * @return Collection<int, Plan>
     */
    public function activeOptions(bool $hourlyOnly = false): Collection
    {
        return Plan::query()
            ->active()
            ->when($hourlyOnly, fn (Builder $query) => $query->where('duration_unit', PlanDurationUnit::Hours->value))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'price', 'duration_unit', 'duration_days', 'duration_hours']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Plan
    {
        $plan = new Plan($this->withDurationRules($data));
        $plan->is_active = true;
        $plan->save();

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Plan $plan, array $data): Plan
    {
        $plan->update($this->withDurationRules($data));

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

    /**
     * Soft deletes the plan, keeping who deleted it. Its subscriptions keep their terms
     * (snapshots) and still show its name; it can't be chosen or renewed any more.
     */
    public function delete(Plan $plan, int $userId): void
    {
        DB::transaction(function () use ($plan, $userId): void {
            $plan->deleted_by = $userId;
            $plan->save();
            $plan->delete();
        });
    }

    public function restore(Plan $plan): void
    {
        $plan->deleted_by = null;
        $plan->restore();
    }

    /**
     * An hourly plan lasts one day, ends by midnight and can't be frozen (D-33), so
     * subscriptions keep the day-based date math; a day-based plan has no hours.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDurationRules(array $data): array
    {
        $unit = PlanDurationUnit::from($data['duration_unit'] ?? PlanDurationUnit::Days->value);

        if ($unit === PlanDurationUnit::Hours) {
            return array_merge($data, [
                'duration_unit' => $unit,
                'duration_days' => 1,
                'max_freeze_days' => 0,
            ]);
        }

        return array_merge($data, [
            'duration_unit' => $unit,
            'duration_hours' => null,
        ]);
    }
}
