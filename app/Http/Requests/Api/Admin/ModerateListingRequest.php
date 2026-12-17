<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ModerateListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'moderation_status' => ['required', 'string', 'in:normal,flagged,removed'],
            'reason' => [
                'nullable',
                'required_if:moderation_status,removed',
                'string',
                'min:5',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'moderation_status.in' => 'Le statut de modération est invalide.',
            'reason.required_if' => 'Un motif est obligatoire lorsqu’une annonce est retirée.',
            'reason.min' => 'Le motif doit contenir au moins 5 caractères.',
        ];
    }
}
