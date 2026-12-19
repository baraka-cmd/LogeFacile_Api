<?php

namespace App\Http\Requests\Api\Admin\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupportTicketPriorityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'priority' => ['required', 'string', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
