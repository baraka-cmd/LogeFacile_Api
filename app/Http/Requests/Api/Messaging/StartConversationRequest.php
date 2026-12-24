<?php

namespace App\Http\Requests\Api\Messaging;

use Illuminate\Foundation\Http\FormRequest;

class StartConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'listing_id' => ['nullable', 'integer', 'exists:annonces,id', 'required_without:visit_id'],
            'visit_id' => ['nullable', 'integer', 'exists:visits,id', 'required_without:listing_id'],
        ];
    }
}
