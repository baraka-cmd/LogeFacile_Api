<?php

namespace App\Http\Requests\Api\Admin;

use App\Models\Visit;
use App\Models\VisitDispute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminVisitIndexRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(Visit::STATUSES)],
            'absence_reported' => ['sometimes', 'boolean'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'tenant_id' => ['nullable', 'integer', 'exists:users,id'],
            'listing_id' => ['nullable', 'integer', 'exists:annonces,id'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'neighborhood' => ['nullable', 'string', 'max:100'],
            'has_dispute' => ['nullable', 'boolean'],
            'dispute_status' => ['nullable', Rule::in(VisitDispute::STATUSES)],
        ];
    }
}