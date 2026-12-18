<?php

namespace App\Http\Requests\Api\Listing;

use App\Models\Listing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PublicListingIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $aliases = [
            'search' => 'q',
            'neighborhood' => 'quartier',
            'city' => 'ville',
            'territory' => 'territoire',
            'rent_min' => 'loyer_min',
            'monthly_rent_min' => 'loyer_min',
            'rent_max' => 'loyer_max',
            'monthly_rent_max' => 'loyer_max',
            'bedrooms' => 'chambres',
            'type' => 'property_type',
        ];

        foreach ($aliases as $legacy => $canonical) {
            if (! $this->exists($canonical) && $this->exists($legacy)) {
                $this->merge([$canonical => $this->input($legacy)]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'quartier' => ['sometimes', 'nullable', 'string', 'max:150'],
            'province' => ['sometimes', 'nullable', 'string', 'max:120'],
            'ville' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territoire' => ['sometimes', 'nullable', 'string', 'max:120'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:120'],
            'loyer_min' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'loyer_max' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'currency' => ['sometimes', 'nullable', 'string', Rule::in(['USD', 'CDF'])],
            'chambres' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'bedrooms_min' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'bedrooms_mode' => ['sometimes', 'string', Rule::in(['exact', 'minimum'])],
            'property_type' => [
                'sometimes',
                'nullable',
                Rule::in(Listing::PROPERTY_TYPES),
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'sort' => ['sometimes', Rule::in(['recent', 'relevance', 'popular', 'rent_asc', 'rent_desc', 'bedrooms_desc'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $minimum = $this->input('loyer_min');
            $maximum = $this->input('loyer_max');

            $sort = $this->input('sort', 'recent');
            $requiresCurrency = $minimum !== null || $maximum !== null
                || in_array($sort, ['rent_asc', 'rent_desc'], true);

            if ($requiresCurrency && ! in_array($this->input('currency'), ['USD', 'CDF'], true)) {
                $validator->errors()->add(
                    'currency',
                    'Veuillez choisir USD ou CDF pour filtrer ou trier les loyers.',
                );
            }

            if ($minimum !== null && $maximum !== null
                && is_numeric($minimum) && is_numeric($maximum)
                && (float) $minimum > (float) $maximum) {
                $validator->errors()->add(
                    'loyer_max',
                    'Le loyer maximum doit être supérieur ou égal au loyer minimum.',
                );
            }
        });
    }
}
