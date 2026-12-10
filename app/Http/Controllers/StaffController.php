<?php

namespace App\Http\Controllers;

use App\Http\Requests\Staff\ActivateStaffRequest;
use App\Http\Requests\Staff\DeactivateStaffRequest;
use App\Http\Requests\Staff\DeleteStaffRequest;
use App\Http\Requests\Staff\IndexStaffRequest;
use App\Http\Requests\Staff\RestoreStaffRequest;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Models\User;
use App\Services\StaffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(private readonly StaffService $staffService) {}

    public function index(IndexStaffRequest $request): View
    {
        $deleted = $request->validated('status') === 'deleted';
        $users = $this->staffService->paginate($deleted);

        return view('staff.index', compact('users', 'deleted'));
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

    public function activate(ActivateStaffRequest $request, User $user): RedirectResponse
    {
        $this->staffService->activate($user);

        return redirect()
            ->route('staff.index')
            ->with('success', 'Employee Activated Successfully');
    }

    public function destroy(DeleteStaffRequest $request, User $user): RedirectResponse
    {
        $this->staffService->delete($user, $request->user()->id);

        return redirect()
            ->route('staff.index')
            ->with('success', 'Employee Deleted Successfully');
    }

    public function restore(RestoreStaffRequest $request, User $user): RedirectResponse
    {
        abort_unless($user->trashed(), 404);

        $this->staffService->restore($user);

        return redirect()
            ->route('staff.index')
            ->with('success', 'Employee Restored Successfully');
    }
}
