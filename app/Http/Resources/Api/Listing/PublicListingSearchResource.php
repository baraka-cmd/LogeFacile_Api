<?php

namespace App\Http\Resources\Api\Listing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Minimal public payload for catalogue cards; owner contact data belongs
 * exclusively to the listing detail response.
 */
class PublicListingSearchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $image = $this->resource->relationLoaded('image')
            ? $this->resource->image
            : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'property_type' => $this->property_type,
            'neighborhood' => $this->neighborhood,
            'monthly_rent' => (float) $this->monthly_rent,
            'currency' => $this->currency,
            'bedrooms' => $this->bedrooms,
            'status' => $this->status,
            'availability_status' => $this->availability_status,
            'photo' => $image ? [
                'id' => $image->id,
                'url' => $image->url,
                'mime_type' => $image->mime_type,
            ] : null,
            'favorites_count' => (int) ($this->favorites_count ?? 0),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
