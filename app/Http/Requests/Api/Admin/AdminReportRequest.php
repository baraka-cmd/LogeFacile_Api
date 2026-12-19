<?php

namespace App\Http\Requests\Api\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AdminReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // L'authentification et la permission de domaine sont contrôlées par admin.panel.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'period' => $this->input('period', '30d'),
            'timezone' => $this->input('timezone', config('app.timezone', 'UTC')),
            'per_page' => $this->input('per_page', 25),
            'page' => $this->input('page', 1),
        ]);
    }

    public function rules(): array
    {
        return [
            'period' => ['required', 'string', Rule::in(['7d', '30d', '90d', '12m', 'custom'])],
            'timezone' => ['required', 'string', 'timezone'],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group_by' => ['sometimes', 'string', Rule::in(['day', 'week', 'month'])],
            'role' => ['sometimes', 'string', Rule::in(['tenant', 'owner'])],
            'status' => ['sometimes', 'string', Rule::in(['active', 'suspended', 'banned', 'pending', 'awaiting_tenant_confirmation', 'reschedule_pending', 'confirmed', 'rejected', 'cancelled', 'completed', 'no_show', 'expired', 'open', 'resolved', 'closed', 'reopened', 'published', 'hidden', 'removed'])],
            'listing_id' => ['sometimes', 'integer', 'min:1', 'exists:annonces,id'],
            'moderation_status' => ['sometimes', 'string', Rule::in(['normal', 'pending', 'flagged', 'removed'])],
            'neighborhood' => ['sometimes', 'string', 'max:120'],
            'property_type' => ['sometimes', 'string', Rule::in(['apartment', 'house', 'studio', 'villa'])],
            'availability_status' => ['sometimes', 'string', Rule::in(['available', 'rented'])],
            'rating' => ['sometimes', 'integer', 'between:1,5'],
            'category' => ['sometimes', 'string', 'max:50'],
            'priority' => ['sometimes', 'string', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'format' => ['sometimes', 'string', Rule::in(['csv', 'xlsx', 'pdf'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('period') !== 'custom' || !$this->filled('from') || !$this->filled('to')) {
                return;
            }

            try {
                $timezone = (string) $this->input('timezone', config('app.timezone', 'UTC'));
                $from = CarbonImmutable::parse($this->input('from'), $timezone);
                $to = CarbonImmutable::parse($this->input('to'), $timezone);
                if ($from->diffInDays($to) > 365) {
                    $validator->errors()->add('to', 'La période ne peut pas dépasser 366 jours.');
                }

                if ($to->startOfDay()->greaterThan(CarbonImmutable::now($timezone)->startOfDay())) {
                    $validator->errors()->add('to', 'La date de fin ne peut pas être dans le futur.');
                }
            } catch (\Throwable) {
                // Les règles de format signalent déjà les dates incorrectes.
            }
        }];
    }
}
