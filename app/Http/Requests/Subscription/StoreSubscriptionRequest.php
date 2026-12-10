<?php

namespace App\Http\Requests\Subscription;

use App\Enums\PlanDurationUnit;
use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)->withoutTrashed()],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['nullable', Rule::requiredIf(fn (): bool => $this->planIsHourly()), 'date_format:H:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'plan_id.exists' => __('This plan is not active.'),
            'starts_on.after_or_equal' => __('The start date must be today or later.'),
            'start_time.required' => __('Choose a start time for an hourly plan.'),
        ];
    }

    private function planIsHourly(): bool
    {
        $planId = $this->input('plan_id');

        // Only a real positive integer reaches the query: "1.5", "1e3" or an overflowing number
        // would make PostgreSQL raise an error (a 500) instead of a validation message.
        return filter_var($planId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false
            && Plan::whereKey($planId)->where('duration_unit', PlanDurationUnit::Hours->value)->exists();
    }
}
