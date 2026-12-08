<?php

namespace App\Http\Controllers;

use App\Http\Requests\Staff\DeactivateStaffRequest;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Models\User;
use App\Services\StaffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(private readonly StaffService $staffService) {}

    public function index(): View
    {
        $users = $this->staffService->paginate();

        return view('staff.index', compact('users'));
    }

    public function create(): View
    {
        return view('staff.create');
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        $this->staffService->create($request->validated());

        return redirect()
            ->route('staff.index')
            ->with('success', 'Employee Created Successfully');
    }

    public function deactivate(DeactivateStaffRequest $request, User $user): RedirectResponse
    {
        $this->staffService->deactivate($user);

        return redirect()
            ->route('staff.index')
            ->with('success', 'Employee Deactivated Successfully');
    }
}
