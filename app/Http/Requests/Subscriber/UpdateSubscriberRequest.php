<?php

namespace App\Http\Requests\Subscriber;

use App\Models\Subscriber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSubscriberRequest extends FormRequest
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
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'required', 'string', 'max:16', 'regex:/^\+?[0-9]{7,15}$/', Rule::unique('subscribers', 'phone')->ignore($this->route('subscriber'))->withoutTrashed(), $this->notTakenByDeleted(__('A deleted subscriber already has this phone. Restore them instead.'))],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255', Rule::unique('subscribers', 'email')->ignore($this->route('subscriber'))->withoutTrashed(), $this->notTakenByDeleted(__('A deleted subscriber already has this email. Restore them instead.'))],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * The unique rule skips deleted subscribers; this one names them, so staff restore the
     * record instead of hitting the database unique index.
     */
    private function notTakenByDeleted(string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($message): void {
            if (is_string($value) && Subscriber::onlyTrashed()->where($attribute, $value)->exists()) {
                $fail($message);
            }
        };
    }
}
