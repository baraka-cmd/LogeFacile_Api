<?php

namespace App\Http\Requests\Api\ListingReview;

use Illuminate\Foundation\Http\FormRequest;

class StoreListingReviewResponseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
