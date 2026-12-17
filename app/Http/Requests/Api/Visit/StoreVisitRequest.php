<?php

namespace App\Http\Requests\Api\Visit;

use Illuminate\Foundation\Http\FormRequest;

class StoreVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'listing_id' => ['required', 'integer', 'exists:annonces,id'],
            'requested_for' => ['required', 'date', 'after:now'],
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
