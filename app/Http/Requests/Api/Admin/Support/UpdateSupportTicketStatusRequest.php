<?php

namespace App\Http\Requests\Api\Admin\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupportTicketStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([
                'open', 'pending', 'in_progress', 'waiting_user',
                'resolved', 'closed', 'reopened',
            ])],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:status,reopened'],
        ];
    }
}
