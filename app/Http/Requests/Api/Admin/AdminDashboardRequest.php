<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AdminDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // admin.panel middleware authorizes the dashboard route.
    }

    public function rules(): array
    {
        return [
            'period' => ['sometimes', 'string', 'in:today,7d,30d,90d,12m,custom'],
            'from' => ['required_if:period,custom', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'activity_page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'activity_per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('period') !== 'custom' || !$this->filled('from') || !$this->filled('to')) {
                return;
            }

            $from = strtotime($this->input('from'));
            $to = strtotime($this->input('to'));
            if ($from !== false && $to !== false && ($to - $from) / 86400 > 365) {
                $validator->errors()->add('to', 'La période personnalisée ne peut pas dépasser 366 jours.');
            }

            if ($to !== false && $to > strtotime(now(config('app.timezone'))->toDateString())) {
                $validator->errors()->add('to', 'La date de fin ne peut pas être dans le futur.');
            }
        });
    }
}
