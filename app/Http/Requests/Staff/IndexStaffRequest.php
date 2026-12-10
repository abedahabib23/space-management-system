<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class IndexStaffRequest extends FormRequest
{
    protected $redirectRoute = 'staff.index';

    public function authorize(): bool
    {
        return $this->user()->can('manage-staff');
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'in:deleted'],
        ];
    }
}
