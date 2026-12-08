<?php

namespace App\Http\Requests\Plan;

use Illuminate\Foundation\Http\FormRequest;

class TogglePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-plans');
    }

    public function rules(): array
    {
        return [];
    }
}
