<?php

namespace App\Http\Requests\Api\Admin\ListingReview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminListingReviewIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:120'],
            'publication_status' => ['sometimes', 'string', Rule::in(['published', 'hidden', 'pending'])],
            'reported' => ['sometimes', 'boolean'],
            'report_status' => ['sometimes', 'string', Rule::in(['open', 'under_review', 'resolved', 'dismissed', 'escalated'])],
            'rating' => ['sometimes', 'integer', 'between:1,5'],
            'rating_bucket' => ['sometimes', 'string', Rule::in(['negative', 'neutral', 'positive'])],
            'listing_id' => ['sometimes', 'integer', 'exists:annonces,id'],
            'owner_id' => ['sometimes', 'integer', 'exists:users,id'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'period' => ['sometimes', 'string', Rule::in(['today', 'week', 'month', 'custom'])],
            'sort_by' => ['sometimes', 'string', Rule::in(['recent', 'oldest', 'rating_asc', 'rating_desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->input('period') === 'custom'
                && (! $this->filled('date_from') || ! $this->filled('date_to'))) {
                $validator->errors()->add('period', 'Une période personnalisée exige une date de début et une date de fin.');
            }
        });
    }
}
