<?php

namespace App\Http\Requests\Api\ListingReview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListingReviewReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::in([
                'fake_review',
                'insulting_content',
                'personal_information',
                'unrelated_content',
                'irrelevant_content',
                'harassment',
                'fraudulent_content',
                'misleading_information',
                'spam',
                'discriminatory_content',
                'other',
            ])],
            'details' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
