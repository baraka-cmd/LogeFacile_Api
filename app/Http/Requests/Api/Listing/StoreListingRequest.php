<?php

namespace App\Http\Requests\Api\Listing;

use App\Models\Listing;
use App\Models\Admin\Setting;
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
            'property_type' => ['nullable', Rule::in(Listing::PROPERTY_TYPES)],
            'neighborhood' => ['nullable', 'string', 'min:2', 'max:150'],
            'province' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'territory' => ['nullable', 'string', 'max:120'],
            'commune' => ['nullable', 'string', 'max:120'],
            'monthly_rent' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'currency' => ['sometimes', 'required', 'string', Rule::in(Setting::get('real_estate.allowed_currencies', ['USD', 'CDF']))],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'min:10', 'max:10000'],
        ];
    }
}
