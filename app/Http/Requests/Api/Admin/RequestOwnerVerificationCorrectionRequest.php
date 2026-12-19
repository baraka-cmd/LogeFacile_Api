<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RequestOwnerVerificationCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category' => ['required', 'string', 'in:general,identity,authority,document,additional'],
            'reason' => ['required', 'string', 'min:5', 'max:1500'],
            'expected_action' => ['nullable', 'string', 'max:1500'],
            'document_id' => ['nullable', 'integer', 'min:1'],
            'due_at' => ['nullable', 'date', 'after:today'],
        ];
    }
}
