<?php

namespace App\\Http\\Requests\\Api\\Admin;

use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class ResolveListingReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'resolution_code' => ['required', 'string', Rule::in([
                'issue_confirmed',
                'not_confirmed',
                'duplicate',
                'insufficient_information',
                'moderation_applied',
            ])],
            'resolution' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
