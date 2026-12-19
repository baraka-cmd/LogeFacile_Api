<?php

namespace App\\Http\\Requests\\Api\\Listing;

use App\\Models\\ListingReport;
use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class StoreListingReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isTenant() === true;
    }

    public function rules(): array
    {
        return [
            'reason_code' => ['required', 'string', Rule::in(ListingReport::REASONS)],
            'description' => ['nullable', 'string', 'max:1500', 'required_if:reason_code,other'],
        ];
    }
}
