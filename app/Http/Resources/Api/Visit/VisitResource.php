<?php

namespace App\Http\Resources\Api\Visit;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class VisitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $listing = $this->resource->relationLoaded('listing') ? $this->resource->listing : null;
        $owner = $this->resource->relationLoaded('owner') ? $this->resource->owner : null;
        $tenant = $this->resource->relationLoaded('tenant') ? $this->resource->tenant : null;
        $actor = $request->user();
        $isOwner = $actor && $actor->id === $this->owner_id;
        $isTenant = $actor && $actor->id === $this->tenant_id;

        $activeDate = match ($this->status) {
            'awaiting_tenant_confirmation', 'reschedule_pending' => $this->proposed_for,
            'confirmed', 'completed', 'no_show' => $this->scheduled_at,
            'cancelled' => $this->scheduled_at ?: ($this->proposed_for ?: $this->requested_for),
            'expired' => $this->proposed_for ?: ($this->scheduled_at ?: $this->requested_for),
            default => $this->requested_for,
        };

        $nextActionBy = match (true) {
            $this->status === 'pending' => 'owner',
            $this->status === 'awaiting_tenant_confirmation' => 'tenant',
            $this->status === 'reschedule_pending' && $this->proposed_by === $this->owner_id => 'tenant',
            $this->status === 'reschedule_pending' && $this->proposed_by === $this->tenant_id => 'owner',
            default => 'none',
        };

        $permissions = [
            'can_accept' => $actor && Gate::forUser($actor)->allows('accept', $this->resource),
            'can_reject' => $actor && Gate::forUser($actor)->allows('reject', $this->resource),
            'can_confirm' => $actor && Gate::forUser($actor)->allows('confirm', $this->resource),
            'can_decline_proposal' => $actor && Gate::forUser($actor)->allows('declineProposal', $this->resource),
            'can_propose_time' => $actor && Gate::forUser($actor)->allows('proposeTime', $this->resource),
            'can_cancel' => $actor && Gate::forUser($actor)->allows('cancel', $this->resource),
            'can_complete' => $actor && Gate::forUser($actor)->allows('complete', $this->resource)
                && $this->scheduled_at?->isPast(),
            'can_mark_no_show' => $actor && Gate::forUser($actor)->allows('markNoShow', $this->resource)
                && $this->scheduled_at?->isPast(),
        ];

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'listing_id' => $this->listing_id,
            'tenant_id' => $this->tenant_id,
            'owner_id' => $this->owner_id,
            'requested_at' => $this->created_at?->toISOString(),
            'requested_for' => $this->requested_for?->toISOString(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'proposed_for' => $this->proposed_for?->toISOString(),
            'proposed_by' => $this->proposed_by,
            'proposed_by_name' => $this->whenLoaded('proposer', fn () =>
                $this->proposer?->profile?->full_name ?: $this->proposer?->name),
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'active_scheduled_at' => $activeDate?->toISOString(),
            'next_action_by' => $nextActionBy,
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
                'availability_status' => $listing->availability_status,
                'photo_url' => $listing->relationLoaded('image') ? $listing->image?->url : null,
            ] : null,
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->profile?->full_name ?: $tenant->name,
                'phone' => $isOwner ? $tenant->profile?->phone : null,
                'avatar_url' => $tenant->profile?->avatar_url,
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->profile?->full_name ?: $owner->name,
                'phone' => $isTenant
                    ? ($owner->profile?->contact_phone_visible === true
                        ? $owner->profile?->public_phone
                        : null)
                    : null,
                'avatar_url' => $owner->profile?->avatar_url,
            ] : null,
            'permissions' => $permissions,
            'history' => $this->whenLoaded('histories', fn () => $this->histories
                ->map(fn ($event) => [
                    'id' => $event->id,
                    'action' => $event->action,
                    'old_status' => $event->old_status,
                    'new_status' => $event->new_status,
                    'reason' => $event->reason,
                    'metadata' => $event->metadata,
                    'actor_name' => $event->actor?->profile?->full_name ?: $event->actor?->name,
                    'created_at' => $event->created_at?->toISOString(),
                ])->values()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
