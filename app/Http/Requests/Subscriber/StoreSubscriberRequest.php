<?php

namespace App\Http\Requests\Subscriber;

use App\Models\Subscriber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSubscriberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => Subscriber::normalizePhone($this->input('phone'))]);
        }

        // Emails are stored lowercase, so "Ali@Gmail.com" is accepted and stays unique against "ali@gmail.com".
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:16', 'regex:/^\+?[0-9]{7,15}$/', Rule::unique('subscribers', 'phone')],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('subscribers', 'email')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
