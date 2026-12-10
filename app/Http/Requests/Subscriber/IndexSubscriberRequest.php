<?php

namespace App\Http\Requests\Subscriber;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexSubscriberRequest extends FormRequest
{
    protected $redirectRoute = 'subscribers.index';

    /**
     * Anyone may list; only an Admin may list the deleted ones.
     */
    public function authorize(): bool
    {
        // input(), not query(): validation reads input() too, which takes a JSON body even on GET.
        return $this->input('status') !== 'deleted' || $this->user()->can('toggle-subscriber');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'deleted'])],
        ];
    }
}
