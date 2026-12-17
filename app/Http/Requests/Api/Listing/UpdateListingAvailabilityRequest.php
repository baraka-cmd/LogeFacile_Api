<?php

namespace App\Http\Requests\Api\Listing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateListingAvailabilityRequest extends FormRequest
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
            'availability_status' => [
                'required',
                'string',
                Rule::in(['available', 'rented']),
            ],
        ];
    }
}
