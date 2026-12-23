<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateBackupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\Backup::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\pN][\pL\pN ._()\-]{1,119}$/u'],
            'scope' => ['required', Rule::in(['database', 'files', 'full'])],
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }
}
