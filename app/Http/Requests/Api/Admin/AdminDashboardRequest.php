<?php

namespace App\Http\Requests\Api\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AdminDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // L'accès est déjà contrôlé par auth:sanctum et admin.panel.
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'period' => $this->input('period', '30d'),
            'timezone' => $this->input('timezone', config('app.timezone', 'UTC')),
            'activity_page' => $this->input('activity_page', 1),
            'activity_per_page' => $this->input('activity_per_page', 10),
        ]);
    }

    public function rules(): array
    {
        return [
            'period' => ['required', 'string', 'in:7d,30d,90d,12m,custom'],
            'timezone' => ['required', 'string', 'timezone'],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'activity_page' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'activity_per_page' => ['sometimes', 'integer', 'min:1', 'max:25'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('period') !== 'custom'
                    || !$this->filled('from')
                    || !$this->filled('to')) {
                    return;
                }

                try {
                    $from = new \DateTimeImmutable($this->input('from'));
                    $to = new \DateTimeImmutable($this->input('to'));
                    if ($from->diff($to)->days > 365) {
                        $validator->errors()->add('to', 'La période personnalisée ne peut pas dépasser 366 jours.');
                    }

                    $timezone = (string) $this->input('timezone', config('app.timezone', 'UTC'));
                    $today = CarbonImmutable::now($timezone)->toDateString();
                    if ($this->input('to') > $today) {
                        $validator->errors()->add('to', 'La date de fin ne peut pas être dans le futur.');
                    }
                } catch (\Throwable) {
                    // Les règles de format gèrent déjà les dates invalides.
                }
            },
        ];
    }
}
