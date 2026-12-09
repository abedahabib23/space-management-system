<?php

namespace App\Http\Requests\SubscriptionFreeze;

use Illuminate\Foundation\Http\FormRequest;

class StoreSubscriptionFreezeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each subscription has its own freeze form on the subscriber page;
     * a separate error bag shows the errors on the form that was sent.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = 'freeze-'.$this->route('subscription')->id;
    }

    public function rules(): array
    {
        return [
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'starts_on.after_or_equal' => __('The freeze must start today or later.'),
            'ends_on.after_or_equal' => __("The freeze can't end before it starts."),
        ];
    }
}
