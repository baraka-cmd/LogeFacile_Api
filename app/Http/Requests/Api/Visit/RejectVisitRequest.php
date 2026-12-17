<?php

namespace App\Http\Requests\Api\Visit;

use Illuminate\Foundation\Http\FormRequest;

class RejectVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
