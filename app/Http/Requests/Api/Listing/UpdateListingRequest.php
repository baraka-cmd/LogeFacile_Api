<?php

namespace App\Http\Requests\Api\Listing;

use App\Models\Listing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $listing = $this->route('listing');
        return $listing !== null
            && $this->user() !== null
            && $this->user()->can('update', $listing);
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:5', 'max:255'],
            'property_type' => [
                'sometimes',
                'required',
                Rule::in(Listing::PROPERTY_TYPES),
            ],
            'province' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territory' => ['sometimes', 'nullable', 'string', 'max:120'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:120'],
            'neighborhood' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'monthly_rent' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:9999999999'],
            'currency' => ['sometimes', 'required', 'string', Rule::in(['USD', 'CDF'])],
            'bedrooms' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'description' => ['sometimes', 'required', 'string', 'min:10', 'max:10000'],
            'status' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('owner_id')) {
            $this->request->remove('owner_id');
        }
    }
}
