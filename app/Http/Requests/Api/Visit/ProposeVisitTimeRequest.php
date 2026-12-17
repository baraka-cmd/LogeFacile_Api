<?php

namespace App\Http\Requests\Api\Visit;

use Illuminate\Foundation\Http\FormRequest;

class ProposeVisitTimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'proposed_for' => ['required', 'date', 'after:now'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
