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
            'title' => ['required', 'string', 'min:5', 'max:255'],
            'property_type' => ['sometimes', 'required', Rule::in(Listing::PROPERTY_TYPES)],
            'province' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territory' => ['sometimes', 'nullable', 'string', 'max:120'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:120'],
            'neighborhood' => ['required', 'string', 'min:2', 'max:150'],
            'monthly_rent' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'currency' => ['sometimes', 'required', 'string', Rule::in(['USD', 'CDF'])],
            'bedrooms' => ['required', 'integer', 'min:0', 'max:100'],
            'description' => ['required', 'string', 'min:10', 'max:10000'],
        ];
    }
}
