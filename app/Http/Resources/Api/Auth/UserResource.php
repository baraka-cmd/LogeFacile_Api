<?php

namespace App\Http\Resources\Api\Auth;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transformer la ressource en tableau
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'avatar' => $this->avatar_url,
            'email_verified_at' => $this->email_verified_at?->format('Y-m-d H:i:s'),

            // Profil détaillé
            'profile' => [
                'first_name' => $this->profile?->first_name,
                'last_name' => $this->profile?->last_name,
                'phone' => $this->profile?->phone,
                'public_phone' => $this->profile?->public_phone,
                'contact_phone_visible' => $this->profile?->contact_phone_visible ?? false,
                'birth_date' => $this->profile?->birth_date?->format('Y-m-d'),
                'gender' => $this->profile?->gender,
                'country' => $this->profile?->country,
                'city' => $this->profile?->city,
                'address' => $this->profile?->address,
                'language' => $this->profile?->language ?? 'fr',
                'currency' => $this->profile?->currency ?? 'FCFA',
                'newsletter_subscribed' => $this->profile?->newsletter_subscribed ?? true,
                'sms_notifications' => $this->profile?->sms_notifications ?? true,
                'push_notifications' => $this->profile?->push_notifications ?? true,
            ],

            // Rôles
            'roles' => $this->whenLoaded('roles', function () {
                return $this->roles
                    ->where('is_active', true)
                    ->map(function ($role) {
                        return [
                            'id' => $role->id,
                            'name' => $role->name,
                            'display_name' => $role->display_name,
                        ];
                    });
            }),
            'permissions' => $this->whenLoaded('roles', function () {
                $this->roles->loadMissing('permissions');

                return $this->roles
                    ->where('is_active', true)
                    ->flatMap(fn ($role) => $role->permissions
                        ->where('is_active', true)
                        ->pluck('name'))
                    ->unique()
                    ->values();
            }),

            // Statut du compte
            'is_active' => $this->is_active ?? true,
            'account_status' => $this->account_status ?? (($this->is_active ?? true) ? 'active' : 'deactivated'),
            'is_banned' => $this->account_status === 'banned',
            'is_suspended' => $this->account_status === 'suspended',
            'is_verified' => $this->email_verified_at !== null,

            // Dates
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Ajouter des métadonnées à la réponse
     *
     * @return array<string, mixed>
     */
    public function with(Request $request): array
    {
        return [
            'success' => true,
        ];
    }
}
