<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $owner = $this->resource->relationLoaded('owner')
            ? $this->resource->owner
            : null;
        $ownerProfile = $owner?->relationLoaded('profile')
            ? $owner->profile
            : null;
        $image = $this->resource->relationLoaded('image')
            ? $this->resource->image
            : null;
        $verification = $owner?->relationLoaded('latestOwnerVerificationCase')
            ? $owner->latestOwnerVerificationCase
            : null;

        $canViewContact = $request->user()?->isAdmin()
            || $request->user()?->hasPermission('admin.listings.view_details')
            || $request->user()?->hasPermission('admin.listings.manage');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'property_type' => $this->property_type,
            'neighborhood' => $this->neighborhood,
            'province' => $this->province,
            'city' => $this->city,
            'territory' => $this->territory,
            'commune' => $this->commune,
            'monthly_rent' => (float) $this->monthly_rent,
            'currency' => $this->currency,
            'bedrooms' => (int) $this->bedrooms,
            'publication_status' => $this->status,
            'status' => $this->status,
            'availability_status' => $this->availability_status,
            'moderation_status' => $this->moderation_status,
            'lifecycle_status' => $this->deleted_at ? 'archived' : 'active',
            'archived_at' => $this->deleted_at?->toISOString(),
            'moderation_reason' => $this->moderation_reason,
            'moderated_at' => $this->moderated_at?->toISOString(),
            'moderated_by' => $this->moderated_by,
            'photo' => $image ? [
                'id' => $image->id,
                'url' => $image->url,
                'mime_type' => $image->mime_type,
            ] : null,
            'photos' => $this->whenLoaded('images', fn () => $this->images->map(fn ($photo) => [
                'id' => $photo->id,
                'url' => $photo->url,
                'mime_type' => $photo->mime_type,
                'position' => $photo->position,
            ])->values()),
            'proprietaire' => $owner ? [
                'id' => $owner->id,
                'nom' => $owner->name,
                'account_status' => $owner->account_status,
                'is_active' => (bool) $owner->is_active,
                'verification' => $verification ? [
                    'status' => $verification->status,
                    'identity_status' => $verification->identity_status,
                    'authority_status' => $verification->authority_status,
                ] : null,
                'telephone' => $canViewContact ? $ownerProfile?->public_phone : null,
            ] : null,
            'visits' => [
                'total' => (int) ($this->visits_total ?? 0),
                'pending' => (int) ($this->visits_pending ?? 0),
                'confirmed' => (int) ($this->visits_confirmed ?? 0),
                'completed' => (int) ($this->visits_completed ?? 0),
                'cancelled' => (int) ($this->visits_cancelled ?? 0),
                'disputed' => (int) ($this->visits_disputed ?? 0),
            ],
            'reviews' => [
                'count' => (int) ($this->reviews_count ?? 0),
                'hidden' => (int) ($this->reviews_hidden_count ?? 0),
                'reported' => (int) ($this->reviews_reported_count ?? 0),
                'average' => $this->reviews_average !== null ? (float) $this->reviews_average : null,
            ],
            'reports_count' => (int) ($this->reports_count ?? 0),
            'open_reports_count' => (int) ($this->open_reports_count ?? 0),
            'created_at' => $this->created_at?->toISOString(),
            'published_at' => $this->published_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
