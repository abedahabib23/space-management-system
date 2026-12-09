<?php

namespace App\Http\Requests\Plan;

use App\Models\Plan;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-plans');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && Plan::nameTaken($value, $this->route('plan')?->getKey())) {
                    $fail('validation.unique')->translate();
                }
            }],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'max_freeze_days' => ['required', 'integer', 'min:0', 'lte:duration_days'],
            'included_hours' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'features' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
