<?php

namespace App\Http\Requests\SubscriptionUsage;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSubscriptionUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'used_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hours' => ['required', 'integer', 'min:0', 'max:999'],
            'minutes' => ['required', 'integer', 'min:0', 'max:59'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && (int) $this->input('hours') * 60 + (int) $this->input('minutes') < 1) {
                    $validator->errors()->add('minutes', __('Enter the time used.'));
                }
            },
        ];
    }
}
