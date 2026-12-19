<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminListingIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'publication_status' => ['nullable', 'string', Rule::in(['draft', 'published'])],
            'status' => ['nullable', 'string', Rule::in(['draft', 'published', 'rented'])],
            'availability_status' => ['nullable', 'string', Rule::in(['available', 'rented'])],
            'moderation_status' => ['nullable', 'string', Rule::in(['normal', 'pending', 'compliant', 'flagged', 'under_review', 'removed', 'reinstated'])],
            'lifecycle_status' => ['nullable', 'string', Rule::in(['active', 'archived'])],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'owner_search' => ['nullable', 'string', 'max:150'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'property_type' => ['nullable', 'string', Rule::in(\App\Models\Listing::PROPERTY_TYPES)],
            'report_status' => ['nullable', 'string', Rule::in(\App\Models\ListingReport::STATUSES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', Rule::in(['USD', 'CDF'])],
            'sort' => ['nullable', 'string', Rule::in(['created_at', 'published_at', 'monthly_rent', 'moderation_status'])],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('sort') === 'monthly_rent' && ! $this->filled('currency')) {
                $validator->errors()->add('currency', 'La devise est obligatoire pour trier les loyers.');
            }
        });
    }
}
