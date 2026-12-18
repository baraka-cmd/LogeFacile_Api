<?php

namespace App\Http\Requests\Api\Visit;

use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VisitIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(Visit::STATUSES)],
            'category' => ['sometimes', 'string', Rule::in([
                'action_required', 'pending', 'confirmed', 'today', 'upcoming', 'completed', 'history',
            ])],
            'listing_id' => ['sometimes', 'integer', 'min:1'],
            'q' => ['sometimes', 'string', 'max:120'],
            'search' => ['sometimes', 'string', 'max:120'],
            'period' => ['sometimes', 'string', Rule::in(['today', 'upcoming', 'past'])],
            'date_field' => ['sometimes', 'string', Rule::in(['requested', 'appointment'])],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort' => ['sometimes', 'string', Rule::in(['newest', 'oldest', 'appointment', 'appointment_asc', 'appointment_desc'])],
            'direction' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
        ];
    }
}
