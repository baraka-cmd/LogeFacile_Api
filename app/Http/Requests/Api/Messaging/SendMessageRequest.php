<?php

namespace App\Http\Requests\Api\Messaging;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:5000'],
            'idempotency_key' => ['required', 'uuid'],
            'listing_id' => ['nullable', 'integer', 'exists:annonces,id'],
            'visit_id' => ['nullable', 'integer', 'exists:visits,id'],
        ];
    }
}
