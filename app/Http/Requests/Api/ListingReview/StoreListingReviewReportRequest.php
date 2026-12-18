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
                'insulting_content',
                'personal_information',
                'unrelated_content',
                'harassment',
                'fraudulent_content',
                'other',
            ])],
            'details' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
