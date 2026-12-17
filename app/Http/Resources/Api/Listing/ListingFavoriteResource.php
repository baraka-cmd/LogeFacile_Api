<?php

namespace App\Http\Resources\Api\Listing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingFavoriteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $favorite = $this->resource;
        $listing = $favorite->listing;

        if (! $listing || ! $favorite->getAttribute('is_publicly_visible')) {
            return [
                'id' => (int) $favorite->listing_id,
                'title' => 'Annonce momentanément indisponible',
                'property_type' => 'apartment',
                'neighborhood' => '',
                'monthly_rent' => 0,
                'currency' => 'USD',
                'bedrooms' => 0,
                'description' => 'Les informations de cette annonce ne sont plus accessibles.',
                'status' => 'unavailable',
                'availability_status' => 'unavailable',
                'is_unavailable' => true,
                'favorited_at' => $favorite->getAttribute('favorited_at'),
            ];
        }

        $listing->setAttribute(
            'favorited_at',
            $favorite->getAttribute('favorited_at'),
        );

        // A rented listing remains in the tenant's saved history, but its
        // former public contact channel must no longer be disclosed.
        if ($listing->availability_status !== 'available') {
            $listing->setAttribute('hide_owner_contact', true);
        }

        $data = (new PublicListingResource($listing))->resolve($request);
        $data['is_unavailable'] = false;

        return $data;
    }
}
