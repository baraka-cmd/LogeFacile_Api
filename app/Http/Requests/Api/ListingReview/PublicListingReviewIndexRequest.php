<?php

namespace App\Http\Requests\Api\ListingReview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicListingReviewIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('with_photos')) {
            $this->merge(['with_photos' => $this->boolean('with_photos')]);
        }
    }

    public function rules(): array
    {
        return [
            'rating' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'with_photos' => ['sometimes', 'boolean'],
            'sort_by' => ['sometimes', 'string', Rule::in(['recent', 'rating_desc', 'rating_asc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
