<?php

namespace App\Http\Controllers;

use App\Http\Requests\Plan\IndexPlanRequest;
use App\Http\Requests\Plan\StorePlanRequest;
use App\Http\Requests\Plan\TogglePlanRequest;
use App\Http\Requests\Plan\UpdatePlanRequest;
use App\Models\Plan;
use App\Services\PlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function __construct(private readonly PlanService $planService) {}

    public function index(IndexPlanRequest $request): View
    {
        $filters = $request->validated();
        $plans = $this->planService->paginate($filters);

        return view('plans.index', compact('plans', 'filters'));
    }

    public function create(): View
    {
        return view('plans.create');
    }

    public function store(StorePlanRequest $request): RedirectResponse
    {
        $this->planService->create($request->validated());

        return redirect()
            ->route('plans.index')
            ->with('success', 'Plan Created Successfully');
    }

    public function show(Plan $plan): View
    {
        return view('plans.show', compact('plan'));
    }

    public function edit(Plan $plan): View
    {
        $unitLocked = $plan->hasSubscriptions();

        return view('plans.edit', compact('plan', 'unitLocked'));
    }

    public function update(UpdatePlanRequest $request, Plan $plan): RedirectResponse
    {
        $this->planService->update($plan, $request->validated());

        return redirect()
            ->route('plans.index')
            ->with('success', 'Plan Updated Successfully');
    }

    public function activate(TogglePlanRequest $request, Plan $plan): RedirectResponse
    {
        $this->planService->activate($plan);

        return redirect()
            ->route('plans.show', $plan)
            ->with('success', 'Plan Activated Successfully');
    }

    public function deactivate(TogglePlanRequest $request, Plan $plan): RedirectResponse
    {
        $this->planService->deactivate($plan);

        return redirect()
            ->route('plans.show', $plan)
            ->with('success', 'Plan Deactivated Successfully');
    }

    public function destroy(TogglePlanRequest $request, Plan $plan): RedirectResponse
    {
        $this->planService->delete($plan, $request->user()->id);

        return redirect()
            ->route('plans.index')
            ->with('success', 'Plan Deleted Successfully');
    }

    public function restore(TogglePlanRequest $request, Plan $plan): RedirectResponse
    {
        abort_unless($plan->trashed(), 404);

        $this->planService->restore($plan);

        return redirect()
            ->route('plans.show', $plan)
            ->with('success', 'Plan Restored Successfully');
    }
}
