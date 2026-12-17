<?php

namespace App\Http\Resources\Api\Listing;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isPublicCatalog = str_contains(
            (string) $request->route()?->getActionName(),
            'PublicListingController@index',
        );
        $image = $this->resource instanceof Listing
            && $this->resource->relationLoaded('image')
            ? $this->resource->image
            : null;
        $owner = $this->resource instanceof Listing
            && $this->resource->relationLoaded('owner')
            ? $this->resource->owner
            : null;
        $ownerProfile = $owner instanceof User
            && $owner->relationLoaded('profile')
            ? $owner->profile
            : null;
        $ownerName = $ownerProfile?->full_name
            ?: ($owner?->name ?: null);

        return [
            'id' => $this->id,
            'owner_id' => $isPublicCatalog ? $this->when(false) : $this->owner_id,
            'title' => $this->title,
            'property_type' => $this->property_type,
            'neighborhood' => $this->neighborhood,
            'province' => $this->province,
            'city' => $this->city,
            'territory' => $this->territory,
            'commune' => $this->commune,
            'published_at' => $this->published_at?->toISOString(),
            'monthly_rent' => $this->monthly_rent !== null ? (float) $this->monthly_rent : null,
            'currency' => $this->currency,
            'bedrooms' => $this->bedrooms,
            'description' => $this->description,
            'status' => $this->status,
            'availability_status' => $this->availability_status,
            'moderation_status' => $isPublicCatalog
                ? $this->when(false)
                : $this->moderation_status,
            'moderation_reason' => $isPublicCatalog
                ? $this->when(false)
                : $this->moderation_reason,
            'archived_at' => $isPublicCatalog
                ? $this->when(false)
                : $this->deleted_at?->toISOString(),
            'photo' => $image ? [
                'id' => $image->id,
                'url' => $image->url,
                'mime_type' => $image->mime_type,
            ] : null,
            'photos' => $this->whenLoaded('images', fn () => $this->images
                ->map(fn ($photo) => [
                    'id' => $photo->id,
                    'url' => $photo->url,
                    'mime_type' => $photo->mime_type,
                    'position' => $photo->position,
                ])
                ->values()),
            'favorites_count' => (int) ($this->favorites_count ?? 0),
            'visits_count' => (int) ($this->visit_requests_count ?? $this->visits_count ?? 0),
            'visit_requests_count' => (int) ($this->visit_requests_count ?? $this->visits_count ?? 0),
            'confirmed_visits_count' => (int) ($this->confirmed_visits_count ?? 0),
            'completed_visits_count' => (int) ($this->completed_visits_count ?? 0),
            'proprietaire' => ! $isPublicCatalog && $owner ? [
                'nom' => $ownerName,
                'telephone' => $ownerProfile?->contact_phone_visible
                    ? $ownerProfile->public_phone
                    : null,
            ] : null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
