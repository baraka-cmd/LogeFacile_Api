<?php

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;

class GoogleLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id_token' => ['required', 'string', 'max:8192'],
            'intent' => ['required', 'string', 'in:login,register'],
            'account_type' => ['required_if:intent,register', 'nullable', 'string', 'in:owner,tenant'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'device_type' => ['nullable', 'string', 'max:50'],
        ];
    }
}
