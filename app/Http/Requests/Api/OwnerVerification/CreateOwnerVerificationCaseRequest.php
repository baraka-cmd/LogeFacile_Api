<?php

namespace App\Http\Requests\Api\OwnerVerification;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateOwnerVerificationCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'representation_type' => ['required', Rule::in(['owner', 'mandatary'])],
        ];
    }
}
