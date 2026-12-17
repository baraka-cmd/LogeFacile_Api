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
            'ville' => 'city',
            'territoire' => 'territory',
            'commune' => 'commune',
            'loyer_min' => 'monthly_rent_min',
            'loyer_max' => 'monthly_rent_max',
            'chambres' => 'bedrooms',
            'type' => 'property_type',
        ];

        foreach ($aliases as $canonical => $legacy) {
            if (! $this->exists($canonical) && $this->exists($legacy)) {
                $this->merge([$canonical => $this->input($legacy)]);
            }
        }

        // Les anciens clients ne transmettaient pas la devise : préserver leur
        // comportement historique en interprétant leurs plafonds comme USD.
        if (
            ! $this->exists('currency')
            && ($this->filled('loyer_min') || $this->filled('loyer_max'))
        ) {
            $this->merge(['currency' => 'USD']);
        }
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $minimum = $this->input('loyer_min');
            $maximum = $this->input('loyer_max');

            if (
                is_numeric($minimum)
                && is_numeric($maximum)
                && (float) $minimum > (float) $maximum
            ) {
                $validator->errors()->add(
                    'loyer_min',
                    'Le loyer minimum ne peut pas dépasser le loyer maximum.',
                );
            }
        });
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:150'],
            'quartier' => ['sometimes', 'nullable', 'string', 'max:150'],
            'province' => ['sometimes', 'nullable', 'string', 'max:120'],
            'ville' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territoire' => ['sometimes', 'nullable', 'string', 'max:120'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:120'],
            'loyer_min' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'loyer_max' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'currency' => ['sometimes', 'required', 'string', Rule::in(['USD', 'CDF'])],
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
