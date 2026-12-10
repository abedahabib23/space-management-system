<?php

namespace App\Livewire;

use App\Enums\PlanDurationUnit;
use App\Http\Requests\Plan\StorePlanRequest;
use App\Http\Requests\Plan\UpdatePlanRequest;
use App\Livewire\Concerns\ValidatesWithFormRequest;
use App\Models\Plan;
use App\Services\PlanService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Add / edit a plan in a modal on the page that opened it (Admin only, manage-plans).
 * Validation and rules come from the same Form Requests as the classic routes.
 * Open it with: $dispatch('open-plan-form') to add, $dispatch('open-plan-form', { id }) to edit.
 */
class PlanForm extends Component
{
    use ValidatesWithFormRequest;

    #[Locked]
    public ?int $planId = null;

    /** D-37: a plan with subscriptions keeps its duration unit. */
    #[Locked]
    public bool $unitLocked = false;

    /** Where to go after saving: the page the modal sits on (set once, never from the client). */
    #[Locked]
    public string $returnUrl = '';

    public bool $showModal = false;

    public string $name = '';

    public string $price = '';

    public string $duration_unit = 'days';

    public string $duration_days = '';

    public string $max_freeze_days = '0';

    public string $duration_hours = '';

    public string $features = '';

    public function mount(): void
    {
        $this->returnUrl = url()->current();
    }

    #[On('open-plan-form')]
    public function open(?int $id = null): void
    {
        abort_unless(Gate::allows('manage-plans'), 403);

        $this->resetValidation();
        $this->planId = $id;

        $plan = $id !== null ? Plan::findOrFail($id) : null;

        $this->unitLocked = $plan?->hasSubscriptions() ?? false;
        $this->name = (string) $plan?->name;
        $this->price = (string) $plan?->price;
        $this->duration_unit = $plan?->duration_unit->value ?? PlanDurationUnit::Days->value;
        $this->duration_days = (string) $plan?->duration_days;
        $this->max_freeze_days = (string) ($plan?->max_freeze_days ?? 0);
        $this->duration_hours = (string) $plan?->duration_hours;
        $this->features = (string) $plan?->features;

        $this->showModal = true;
    }

    public function save(PlanService $plans): void
    {
        abort_unless(Gate::allows('manage-plans'), 403);

        $plan = $this->planId !== null ? Plan::findOrFail($this->planId) : null;
        $unit = $this->unitLocked ? $plan->duration_unit->value : $this->duration_unit;

        $data = [
            'name' => $this->name,
            'price' => $this->price,
            'duration_unit' => $unit,
            'features' => $this->features === '' ? null : $this->features,
        ];

        if ($unit === PlanDurationUnit::Hours->value) {
            $data['duration_hours'] = $this->duration_hours;
        } else {
            $data['duration_days'] = $this->duration_days;
            $data['max_freeze_days'] = $this->max_freeze_days;
        }

        if ($plan !== null) {
            $plans->update($plan, $this->validateWithFormRequest(UpdatePlanRequest::class, $data, ['plan' => $plan]));
            session()->flash('success', 'Plan Updated Successfully');
        } else {
            $plans->create($this->validateWithFormRequest(StorePlanRequest::class, $data));
            session()->flash('success', 'Plan Created Successfully');
        }

        $this->redirect($this->returnUrl);
    }

    public function render(): View
    {
        return view('livewire.plan-form');
    }
}
