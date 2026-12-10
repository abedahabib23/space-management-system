<?php

namespace App\Http\Requests\Plan;

use App\Enums\PlanDurationUnit;
use App\Models\Plan;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-plans');
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('duration_unit')) {
            $this->merge(['duration_unit' => 'days']);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && Plan::nameTaken($value, null)) {
                    Plan::nameTakenByDeleted($value, null)
                        ? $fail(__('A deleted plan already has this name. Restore it instead.'))
                        : $fail('validation.unique')->translate();
                }
            }],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'duration_unit' => ['required', Rule::enum(PlanDurationUnit::class)],
            'duration_days' => ['exclude_unless:duration_unit,days', 'required', 'integer', 'min:1', 'max:3650'],
            'max_freeze_days' => ['exclude_unless:duration_unit,days', 'required', 'integer', 'min:0', 'lte:duration_days'],
            'duration_hours' => ['exclude_unless:duration_unit,hours', 'required', 'integer', 'min:1', 'max:12'],
            'features' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
