<?php

namespace App\Http\Requests\Api\Listing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OwnerListingIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isOwner();
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['draft', 'published'])],
            'availability_status' => ['nullable', 'string', Rule::in(['available', 'rented'])],
            'filter' => ['nullable', 'string', Rule::in(['all', 'available', 'draft', 'rented', 'flagged', 'archived'])],
            'property_type' => ['nullable', 'string', Rule::in(['apartment', 'house', 'studio', 'villa'])],
            'sort' => ['nullable', 'string', Rule::in(['recent', 'oldest', 'rent_asc', 'rent_desc', 'favorites', 'visits'])],
            'search' => ['nullable', 'string', 'max:150'],
            'currency' => ['nullable', 'string', Rule::in(['USD', 'CDF'])],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (in_array($this->input('sort'), ['rent_asc', 'rent_desc'], true)
                && blank($this->input('currency'))) {
                $validator->errors()->add(
                    'currency',
                    'Choisissez USD ou CDF pour trier les loyers sans mélanger les devises.',
                );
            }
        });
    }
}
