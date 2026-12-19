<?php

namespace App\Http\Requests\Api\Admin\ListingReview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminListingReviewReportIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', 'string', Rule::in(['open', 'under_review', 'resolved', 'dismissed', 'escalated'])],
            'reason' => ['sometimes', 'string', Rule::in(['fake_review', 'insulting_content', 'harassment', 'personal_information', 'irrelevant_content', 'unrelated_content', 'misleading_information', 'fraudulent_content', 'spam', 'discriminatory_content', 'other'])],
            'listing_id' => ['sometimes', 'integer', 'exists:annonces,id'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
