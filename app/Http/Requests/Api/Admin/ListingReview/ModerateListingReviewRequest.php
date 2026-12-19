<?php

namespace App\Http\Requests\Api\Admin\ListingReview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModerateListingReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['hide', 'keep_published', 'restore'])],
            'reason_code' => ['required', 'string', Rule::in([
                'fake_review', 'insulting_content', 'harassment', 'personal_information',
                'irrelevant_content', 'misleading_information', 'spam',
                'discriminatory_content', 'no_policy_violation', 'previous_decision_reversed', 'other',
            ])],
            'admin_note' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
