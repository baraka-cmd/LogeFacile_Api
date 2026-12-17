<?php

namespace App\Http\Requests\Api\Listing;

use App\Models\Listing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicListingIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $aliases = [
            'quartier' => 'neighborhood',
            'loyer_max' => 'monthly_rent_max',
            'loyer_min' => 'monthly_rent_min',
            'chambres' => 'bedrooms',
            'type' => 'property_type',
            'q' => 'search',
        ];

        foreach ($aliases as $canonical => $legacy) {
            if (! $this->exists($canonical) && $this->exists($legacy)) {
                $this->merge([$canonical => $this->input($legacy)]);
            }
        }
    }

    public function rules(): array
    {
        $maximumRentRules = ['sometimes', 'nullable', 'numeric', 'gt:0'];
        if ($this->filled('loyer_min')) {
            $maximumRentRules[] = 'gte:loyer_min';
        }

        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'quartier' => ['sometimes', 'nullable', 'string', 'max:150'],
            'loyer_min' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'loyer_max' => $maximumRentRules,
            'currency' => ['nullable', 'required_if:sort,rent_asc,rent_desc', 'required_with:loyer_min,loyer_max', Rule::in(['USD', 'CDF'])],
            'chambres' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:30'],
            'bedrooms_min' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:30'],
            'bedrooms_mode' => ['sometimes', Rule::in(['exact', 'minimum'])],
            'property_type' => ['sometimes', 'nullable', Rule::in(Listing::PROPERTY_TYPES)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'sort' => ['sometimes', Rule::in([
                'relevance', 'recent', 'popular', 'rent_asc', 'rent_desc', 'bedrooms_desc',
            ])],
        ];
    }
}
