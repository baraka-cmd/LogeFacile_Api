<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestoreBackupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $backup = $this->route('backup');
        return $backup instanceof \App\Models\Backup
            && ($this->user()?->can('restore', $backup) ?? false);
    }

    public function rules(): array
    {
        return [
            'target' => ['required', Rule::in(['isolated'])],
            'confirmation' => ['required', Rule::in(['RESTORE_ISOLATED'])],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
