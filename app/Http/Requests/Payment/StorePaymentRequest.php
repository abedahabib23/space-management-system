<?php

namespace App\Http\Requests\Payment;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each subscription has its own payment form on the subscriber page;
     * a separate error bag shows the errors on the form that was sent.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = 'payment-'.$this->route('subscription')->id;
    }

    public function rules(): array
    {
        return [
            // The regex keeps forms like "+5" or ".5", which pass numeric, away from bcmath.
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99', 'regex:/^[0-9]{1,8}(\.[0-9]{1,2})?\z/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'form_token' => ['required', 'uuid'],
        ];
    }
}
