<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;

class VoidPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('void-payment');
    }

    /**
     * Each payment row has its own void form; its own error bag keeps the errors there.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = 'void-'.$this->route('payment')->id;
    }

    public function rules(): array
    {
        return [
            'void_reason' => ['required', 'string', 'max:500'],
        ];
    }
}
