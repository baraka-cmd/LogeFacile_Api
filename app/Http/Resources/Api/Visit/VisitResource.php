<?php

namespace App\Http\Resources\Api\Visit;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $listing = $this->resource->relationLoaded('listing')
            ? $this->resource->listing
            : null;
        $owner = $this->resource->relationLoaded('owner')
            ? $this->resource->owner
            : null;
        $tenant = $this->resource->relationLoaded('tenant')
            ? $this->resource->tenant
            : null;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'listing_id' => $this->listing_id,
            'tenant_id' => $this->tenant_id,
            'owner_id' => $this->owner_id,
            'requested_at' => $this->created_at?->toISOString(),
            'requested_for' => $this->requested_for?->toISOString(),
            'proposed_for' => $this->proposed_for?->toISOString(),
            'proposed_by' => $this->proposed_by,
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'status' => $this->status,
            'no_show_by' => $this->no_show_by,
            'no_show_reason' => $this->no_show_reason,
            'no_show_reported_by' => $this->no_show_reported_by,
            'message' => $this->message,
            'rejection_reason' => $this->rejection_reason,
            'cancellation_reason' => $this->cancellation_reason,
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'listing' => $listing ? [
                'id' => $listing->id,
                'title' => $listing->title,
                'property_type' => $listing->property_type,
                'neighborhood' => $listing->neighborhood,
                'monthly_rent' => (float) $listing->monthly_rent,
                'currency' => $listing->currency,
                'bedrooms' => $listing->bedrooms,
                'photo_url' => $listing->relationLoaded('image')
                    ? $listing->image?->url
                    : null,
            ] : null,
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->profile?->full_name ?: $tenant->name,
                'phone' => $tenant->profile?->public_phone,
                'avatar_url' => $tenant->profile?->avatar_url,
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->profile?->full_name ?: $owner->name,
                'phone' => $owner->profile?->public_phone,
                'avatar_url' => $owner->profile?->avatar_url,
            ] : null,
            'history' => $this->whenLoaded('histories', fn () => $this->histories
                ->map(fn ($event) => [
                    'id' => $event->id,
                    'action' => $event->action,
                    'old_status' => $event->old_status,
                    'new_status' => $event->new_status,
                    'reason' => $event->reason,
                    'metadata' => $event->metadata,
                    'actor_name' => $event->actor?->profile?->full_name
                        ?: $event->actor?->name,
                    'created_at' => $event->created_at?->toISOString(),
                ])
                ->values()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
