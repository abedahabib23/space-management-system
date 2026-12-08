<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class DeactivateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $this->user()->can('manage-staff')
            && $target instanceof User
            && $target->role === UserRole::Employee
            && ! $this->user()->is($target);
    }

    public function rules(): array
    {
        return [];
    }
}
