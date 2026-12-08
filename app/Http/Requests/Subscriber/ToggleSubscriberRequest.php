<?php

namespace App\Http\Requests\Subscriber;

use Illuminate\Foundation\Http\FormRequest;

class ToggleSubscriberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('toggle-subscriber');
    }

    public function rules(): array
    {
        return [];
    }
}
