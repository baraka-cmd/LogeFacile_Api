<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNotificationCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'audience' => [
                'required',
                Rule::in(['all', 'tenant', 'owner', 'client', 'seller', 'delivery_driver']),
            ],
            'channels' => ['required', 'array', 'min:1', 'max:1'],
            'channels.*' => ['required', Rule::in(['in_app'])],
        ];
    }
}