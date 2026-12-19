<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewOwnerVerificationDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'review_status' => ['required', Rule::in(['accepted', 'insufficient', 'replacement_required'])],
            'reason' => ['required_unless:review_status,accepted', 'nullable', 'string', 'min:5', 'max:1000'],
        ];
    }
}
