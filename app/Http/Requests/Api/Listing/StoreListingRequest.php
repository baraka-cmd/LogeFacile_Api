<?php

namespace App\Http\Requests\Api\Listing;

use App\Models\Listing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->isOwner();
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'min:5', 'max:255'],
            'property_type' => ['sometimes', 'nullable', Rule::in(Listing::PROPERTY_TYPES)],
            'neighborhood' => ['nullable', 'string', 'min:2', 'max:150'],
            'monthly_rent' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'currency' => ['sometimes', 'nullable', 'string', Rule::in(['USD', 'CDF'])],
            'bedrooms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'min:10', 'max:10000'],
        ];
    }
}
