<?php

namespace App\Http\Requests\Api\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'theme_mode' => ['sometimes', 'required', Rule::in(['system', 'light', 'dark'])],
            'locale' => ['sometimes', 'required', Rule::in(['fr'])],
            'notifications' => [
                'sometimes',
                'array:listing_updates,favorite_availability,platform_announcements',
            ],
            'notifications.listing_updates' => ['sometimes', 'boolean'],
            'notifications.favorite_availability' => ['sometimes', 'boolean'],
            'notifications.platform_announcements' => ['sometimes', 'boolean'],
        ];
    }
}
