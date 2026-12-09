<?php

namespace App\Http\Requests\Dashboard;

use Illuminate\Foundation\Http\FormRequest;

class IndexDashboardRequest extends FormRequest
{
    protected $redirectRoute = 'dashboard';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        if (! $this->user()->can('view-payment-totals')) {
            return [];
        }

        return [
            // Sane year bounds: year 0 or 9999 would fail or silently match nothing on some databases.
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:2099-12-31'],
        ];
    }
}
