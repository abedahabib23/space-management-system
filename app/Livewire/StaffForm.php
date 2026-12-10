<?php

namespace App\Livewire;

use App\Http\Requests\Staff\StoreStaffRequest;
use App\Livewire\Concerns\ValidatesWithFormRequest;
use App\Services\StaffService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Add an employee in a modal on the staff list (Admin only, manage-staff).
 * Validation and rules come from the same Form Request as the classic route.
 * Open it with: $dispatch('open-staff-form').
 */
class StaffForm extends Component
{
    use ValidatesWithFormRequest;

    /** Where to go after saving: the page the modal sits on (set once, never from the client). */
    #[Locked]
    public string $returnUrl = '';

    public bool $showModal = false;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $this->returnUrl = url()->current();
    }

    #[On('open-staff-form')]
    public function open(): void
    {
        abort_unless(Gate::allows('manage-staff'), 403);

        $this->resetValidation();
        $this->reset('name', 'email', 'password', 'password_confirmation');

        $this->showModal = true;
    }

    public function save(StaffService $staff): void
    {
        abort_unless(Gate::allows('manage-staff'), 403);

        $data = [
            'name' => $this->name,
            'email' => $this->email,
            'password' => $this->password,
            'password_confirmation' => $this->password_confirmation,
        ];

        // Like the classic page, the passwords are never sent back to the browser.
        $this->reset('password', 'password_confirmation');

        $staff->create($this->validateWithFormRequest(StoreStaffRequest::class, $data));
        session()->flash('success', 'Employee Created Successfully');

        $this->redirect($this->returnUrl);
    }

    public function render(): View
    {
        return view('livewire.staff-form');
    }
}
