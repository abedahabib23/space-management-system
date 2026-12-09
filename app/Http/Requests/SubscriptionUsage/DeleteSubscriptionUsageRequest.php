<?php

namespace App\Http\Requests\SubscriptionUsage;

use Illuminate\Foundation\Http\FormRequest;

class DeleteSubscriptionUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('delete-usage');
    }

    public function rules(): array
    {
        return [];
    }
}
