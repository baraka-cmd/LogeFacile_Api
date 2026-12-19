<?php

namespace App\Http\Requests\Api\OwnerVerification;

use Illuminate\Foundation\Http\FormRequest;

class UploadOwnerVerificationDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxKilobytes = (int) config('owner_verification.max_file_kilobytes', 5120);

        return [
            'document_type' => ['required', 'string', 'max:60'],
            'document' => ['required', 'file', 'max:' . $maxKilobytes, 'mimetypes:image/jpeg,image/png,application/pdf'],
            'replaces_document_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
