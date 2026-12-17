<?php

namespace App\\Http\\Requests\\Api\\User;

use App\\Support\\NotificationPreferenceRegistry;
use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class UpdateUserPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $allowedKeys = NotificationPreferenceRegistry::keysFor($this->user());

        $rules = [
            'theme_mode' => ['sometimes', 'required', Rule::in(['system', 'light', 'dark'])],
            'locale' => ['sometimes', 'required', Rule::in(['fr'])],
            'notifications' => $allowedKeys === []
                ? ['prohibited']
                : ['sometimes', 'array:'.implode(',', $allowedKeys)],
        ];

        foreach ($allowedKeys as $key) {
            $rules['notifications.'.$key] = ['sometimes', 'boolean'];
        }

        return $rules;
    }
}
