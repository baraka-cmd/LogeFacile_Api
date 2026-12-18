<?php

namespace App\Http\Resources\Api\Listing;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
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

        return [
            'id' => $this->id,
            'title' => $this->title,
            'property_type' => $this->property_type,
            'neighborhood' => $this->neighborhood,
            'province' => $this->province,
            'city' => $this->city,
            'territory' => $this->territory,
            'commune' => $this->commune,
            'published_at' => $this->published_at?->toISOString(),
            'monthly_rent' => (float) $this->monthly_rent,
            'currency' => $this->currency,
            'bedrooms' => $this->bedrooms,
            'description' => $this->description,
            'status' => $this->status,
            'availability_status' => $this->availability_status,
            'favorited_at' => $this->when(
                $this->resource instanceof Listing && $this->resource->getAttribute('favorited_at') !== null,
                fn () => $this->resource->getAttribute('favorited_at'),
            ),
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
                ])
                ->values()),
            'favorites_count' => (int) ($this->favorites_count ?? 0),
            'proprietaire' => $this->when(
                ($request->route('listing') !== null
                    || $this->getAttribute('favorited_at') !== null)
                    && $owner instanceof User,
                fn () => [
                    'nom' => $ownerProfile?->full_name ?: $owner->name,
                    'telephone' => $this->availability_status === 'available'
                        && ! $this->getAttribute('hide_owner_contact')
                        && $ownerProfile?->contact_phone_visible === true
                            ? $ownerProfile->public_phone
                            : null,
                ],
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
