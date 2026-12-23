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
        $images = $this->resource->relationLoaded('images')
            ? $this->resource->images
            : collect($image ? [$image] : []);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'neighborhood' => $this->neighborhood,
            'monthly_rent' => (float) $this->monthly_rent,
            'currency' => $this->currency,
            'bedrooms' => (int) $this->bedrooms,
            'description' => $this->description,
            'status' => $this->status,
            'moderation_status' => $this->moderation_status,
            'moderation_reason' => $this->moderation_reason,
            'moderated_at' => $this->moderated_at?->toISOString(),
            'photo' => $image ? [
                'id' => $image->id,
                'url' => $image->url,
                'mime_type' => $image->mime_type,
            ] : null,
            'photo_url' => $image?->url,
            'images' => $images->map(fn ($photo) => [
                'id' => $photo->id,
                'url' => $photo->url,
                'mime_type' => $photo->mime_type,
                'position' => (int) $photo->position,
            ])->values(),
            'proprietaire' => $owner ? [
                'id' => $owner->id,
                'nom' => $owner->name,
                'telephone' => $ownerProfile?->phone,
            ] : null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
