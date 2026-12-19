<?php

namespace App\\Http\\Requests\\Api\\Admin;

use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class ModerateListingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('moderation_status') && ! $this->filled('action')) {
            $legacyAction = match ($this->input('moderation_status')) {
                'normal' => 'mark_compliant',
                'flagged' => 'flag',
                'removed' => 'remove',
                default => null,
            };

            if ($legacyAction !== null) {
                $this->merge([
                    'action' => $legacyAction,
                    'reason_code' => $this->input('reason_code', 'legacy_moderation'),
                    'removal_scope' => $legacyAction === 'remove'
                        ? $this->input('removal_scope', 'temporary')
                        : $this->input('removal_scope'),
                ]);
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in([
                'mark_compliant',
                'flag',
                'start_review',
                'remove',
                'reinstate',
            ])],
            'reason_code' => ['required', 'string', 'max:50'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'removal_scope' => ['required_if:action,remove', 'nullable', Rule::in(['temporary', 'permanent'])],
            'report_ids' => ['nullable', 'array', 'max:20'],
            'report_ids.*' => ['integer', 'distinct', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'action.in' => 'L’action de modération demandée est invalide.',
            'reason.required' => 'Un motif détaillé est obligatoire.',
            'reason.min' => 'Le motif doit contenir au moins 5 caractères.',
            'removal_scope.required_if' => 'Précisez si le retrait est temporaire ou définitif.',
        ];
    }
}
