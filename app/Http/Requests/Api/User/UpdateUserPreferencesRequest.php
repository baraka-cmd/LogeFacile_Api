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
        $allowedKeys = $this->allowedNotificationKeys();
        $rules = [
            'theme_mode' => ['sometimes', 'required', Rule::in(['system', 'light', 'dark'])],
            'locale' => ['sometimes', 'required', Rule::in(['fr'])],
            'notifications' => [
                'sometimes',
                'array:'.implode(',', $allowedKeys),
            ],
        ];

        foreach ($allowedKeys as $key) {
            $rules['notifications.'.$key] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * N'autorise que les préférences correspondant au rôle authentifié.
     *
     * @return list<string>
     */
    private function allowedNotificationKeys(): array
    {
        $user = $this->user();
        $keys = ['support_replies', 'platform_announcements'];

        if ($user?->isTenant()) {
            $keys = [...$keys, 'visit_updates', 'favorite_availability'];
        }

        if ($user?->isOwner() || $user?->isSeller()) {
            $keys = [...$keys, 'visit_requests', 'visit_updates', 'listing_updates', 'review_received'];
        }

        return array_values(array_unique($keys));
    }
}
