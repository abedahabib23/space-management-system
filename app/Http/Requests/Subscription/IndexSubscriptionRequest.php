<?php

namespace App\Http\Requests\Subscription;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexSubscriptionRequest extends FormRequest
{
    protected $redirectRoute = 'subscriptions.index';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'view' => ['nullable', Rule::in(['near_expiry', 'pending_payment', 'active', 'frozen', 'expired', 'balance'])],
        ];
    }
}
