<?php

namespace App\Http\Resources\Api\Listing;

use App\Models\ListingReviewImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tenantName = $this->tenant?->profile?->full_name
            ?: $this->tenant?->name
            ?: 'Locataire';
        $nameParts = preg_split('/\s+/', trim($tenantName)) ?: [];
        $displayName = count($nameParts) > 1
            ? $nameParts[0].' '.mb_substr(end($nameParts), 0, 1).'.'
            : $tenantName;

        return [
            'id' => $this->id,
            'listing_id' => $this->listing_id,
            'rating' => $this->rating,
            'condition_rating' => $this->condition_rating,
            'listing_accuracy_rating' => $this->listing_accuracy_rating,
            'location_rating' => $this->location_rating,
            'owner_behavior_rating' => $this->owner_behavior_rating,
            'value_rating' => $this->value_rating,
            'title' => $this->title,
            'content' => $this->content,
            'experience_type' => 'visit',
            'status' => $this->status,
            'can_report' => $request->user() !== null && $request->user()->id !== $this->tenant_id,
            'listing' => $this->whenLoaded('listing', fn () => [
                'id' => $this->listing->id,
                'title' => $this->listing->title,
                'neighborhood' => $this->listing->neighborhood,
                'photo_url' => $this->listing->image?->url,
                'monthly_rent' => $this->listing->monthly_rent,
                'currency' => $this->listing->currency,
                'bedrooms' => $this->listing->bedrooms,
                'city' => $this->listing->city,
            ]),
            'tenant' => [
                'name' => $displayName,
                'avatar_url' => $this->tenant?->profile?->avatar_url,
            ],
            'images' => $this->whenLoaded('images', fn () => $this->images
                ->map(fn (ListingReviewImage $image) => [
                    'id' => $image->id,
                    'url' => route('listing-review-images.show', ['image' => $image->id]),
                ])
                ->values()),
            'response' => $this->whenLoaded('response', fn () => $this->response ? [
                'content' => $this->response->content,
                'created_at' => $this->response->created_at?->toISOString(),
                'updated_at' => $this->response->updated_at?->toISOString(),
            ] : null),
            'visit' => $this->whenLoaded('visit', fn () => $this->visit ? [
                'reference' => $this->visit->reference,
                'status' => $this->visit->status,
                'scheduled_at' => $this->visit->scheduled_at?->toISOString(),
                'completed_at' => $this->visit->completed_at?->toISOString(),
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
