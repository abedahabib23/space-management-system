<?php

namespace App\Http\Requests\Plan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPlanRequest extends FormRequest
{
    protected $redirectRoute = 'plans.index';

    /**
     * Anyone may list; only an Admin may list the deleted ones.
     */
    public function authorize(): bool
    {
        // input(), not query(): validation reads input() too, which takes a JSON body even on GET.
        return $this->input('status') !== 'deleted' || $this->user()->can('manage-plans');
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['active', 'inactive', 'deleted'])],
        ];
    }
}
