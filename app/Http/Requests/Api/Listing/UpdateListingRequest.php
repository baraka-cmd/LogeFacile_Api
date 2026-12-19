<?php

namespace App\Http\Requests\Api\Listing;

use App\Models\Listing;
use App\Models\Admin\Setting;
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
            'title' => ['sometimes', $this->listingIsPublished() ? 'required' : 'nullable', 'string', 'min:5', 'max:255'],
            'property_type' => [
                'sometimes',
                $this->listingIsPublished() ? 'required' : 'nullable',
                Rule::in(Listing::PROPERTY_TYPES),
            ],
            'neighborhood' => ['sometimes', $this->listingIsPublished() ? 'required' : 'nullable', 'string', 'min:2', 'max:150'],
            'province' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'territory' => ['sometimes', 'nullable', 'string', 'max:120'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:120'],
            'monthly_rent' => ['sometimes', $this->listingIsPublished() ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'currency' => ['sometimes', 'required', 'string', Rule::in(Setting::get('real_estate.allowed_currencies', ['USD', 'CDF']))],
            'bedrooms' => ['sometimes', $this->listingIsPublished() ? 'required' : 'nullable', 'integer', 'min:0', 'max:100'],
            'description' => ['sometimes', $this->listingIsPublished() ? 'required' : 'nullable', 'string', 'min:10', 'max:10000'],
            'status' => ['prohibited'],
        ];
    }

    private function listingIsPublished(): bool
    {
        return $this->route('listing')?->status === 'published';
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('owner_id')) {
            $this->request->remove('owner_id');
        }
    }
}
