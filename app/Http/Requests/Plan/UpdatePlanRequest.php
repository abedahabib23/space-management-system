<?php

namespace App\Http\Requests\Plan;

use App\Enums\PlanDurationUnit;
use App\Models\Plan;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-plans');
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('duration_unit')) {
            $this->merge(['duration_unit' => $this->route('plan')->duration_unit->value]);
        }
    }

    public function messages(): array
    {
        return [
            'duration_unit.in' => __("This plan already has subscriptions, so its duration unit can't be changed."),
        ];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && Plan::nameTaken($value, $this->route('plan')?->getKey())) {
                    Plan::nameTakenByDeleted($value, $this->route('plan')?->getKey())
                        ? $fail(__('A deleted plan already has this name. Restore it instead.'))
                        : $fail('validation.unique')->translate();
                }
            }],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'duration_unit' => array_filter([
                'required',
                Rule::enum(PlanDurationUnit::class),
                $this->route('plan')->hasSubscriptions() ? Rule::in([$this->route('plan')->duration_unit->value]) : null,
            ]),
            'duration_days' => ['exclude_unless:duration_unit,days', 'required', 'integer', 'min:1', 'max:3650'],
            'max_freeze_days' => ['exclude_unless:duration_unit,days', 'required', 'integer', 'min:0', 'lte:duration_days'],
            'duration_hours' => ['exclude_unless:duration_unit,hours', 'required', 'integer', 'min:1', 'max:12'],
            'features' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
