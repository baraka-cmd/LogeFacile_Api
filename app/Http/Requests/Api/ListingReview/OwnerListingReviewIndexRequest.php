<?php

namespace App\Http\Requests\Api\ListingReview;

use Illuminate\Foundation\Http\FormRequest;

class OwnerListingReviewIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $booleanFilters = [];

        foreach (['with_photos', 'has_response'] as $filter) {
            if ($this->has($filter) && $this->input($filter) !== null) {
                $booleanFilters[$filter] = $this->boolean($filter);
            }
        }

        if ($booleanFilters !== []) {
            $this->merge($booleanFilters);
        }
    }

    public function rules(): array
    {
        return [
            'listing_id' => ['sometimes', 'integer', 'min:1'],
            'rating' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'rating_min' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'rating_max' => ['sometimes', 'nullable', 'integer', 'between:1,5', 'after_or_equal:rating_min'],
            'with_photos' => ['sometimes', 'boolean'],
            'has_response' => ['sometimes', 'nullable', 'boolean'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
