<?php

namespace App\Http\Requests\Api\ListingReview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveListingReviewReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(['keep', 'hide'])],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
