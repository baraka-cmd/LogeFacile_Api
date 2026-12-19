<?php

namespace App\Http\Requests\Api\Admin\Support;

use Illuminate\Foundation\Http\FormRequest;

class AssignSupportTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The admin.panel middleware enforces the domain permission.
    }

    public function rules(): array
    {
        return [
            'assigned_to' => ['present', 'nullable', 'integer', 'exists:users,id'],
        ];
    }
}
