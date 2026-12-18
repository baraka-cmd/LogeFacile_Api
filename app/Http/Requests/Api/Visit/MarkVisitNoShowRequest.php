<?php

namespace App\Http\Requests\Api\Visit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkVisitNoShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'no_show_by' => ['sometimes', 'nullable', Rule::in(['tenant', 'owner', 'both', 'unknown'])],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
