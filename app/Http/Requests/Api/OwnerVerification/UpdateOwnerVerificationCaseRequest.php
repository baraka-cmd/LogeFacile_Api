<?php

namespace App\Http\Requests\Api\OwnerVerification;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOwnerVerificationCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'representation_type' => ['sometimes', 'required', Rule::in(['owner', 'mandatary'])],
        ];
    }
}
