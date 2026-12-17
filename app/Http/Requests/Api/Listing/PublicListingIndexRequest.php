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
            'chambres' => 'bedrooms',
            'type' => 'property_type',
        ];

        foreach ($aliases as $canonical => $legacy) {
            if (! $this->exists($canonical) && $this->exists($legacy)) {
                $this->merge([$canonical => $this->input($legacy)]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'quartier' => ['sometimes', 'nullable', 'string', 'max:150'],
            'loyer_max' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'chambres' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'property_type' => [
                'sometimes',
                'nullable',
                Rule::in(Listing::PROPERTY_TYPES),
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'sort' => ['sometimes', Rule::in(['recent', 'popular', 'rent_asc'])],
        ];
    }
}
