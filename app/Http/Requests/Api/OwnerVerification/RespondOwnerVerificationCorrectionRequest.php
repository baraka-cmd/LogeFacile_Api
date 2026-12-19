<?php

namespace App\Http\Requests\Api\OwnerVerification;

use Illuminate\Foundation\Http\FormRequest;

class RespondOwnerVerificationCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'response_note' => ['required', 'string', 'min:3', 'max:1500'],
        ];
    }
}
