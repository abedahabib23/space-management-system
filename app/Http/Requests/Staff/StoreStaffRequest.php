<?php

namespace App\Http\Requests\Staff;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;

class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-staff');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->withoutTrashed(), function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && User::onlyTrashed()->where('email', $value)->exists()) {
                    $fail(__('A deleted staff member already has this email. Restore them instead.'));
                }
            }],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ];
    }
}
