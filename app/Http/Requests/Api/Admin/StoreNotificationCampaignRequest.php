<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNotificationCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && ($user->isAdmin()
            || $user->hasPermission('admin.notifications.campaigns.manage')
            || $user->hasPermission('admin.notifications.manage'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'audience' => ['required', Rule::in(['all', 'tenant', 'owner'])],
            'channels' => ['required', 'array', 'size:1'],
            'channels.*' => ['required', 'distinct', Rule::in(['in_app'])],
        ];
    }
}
