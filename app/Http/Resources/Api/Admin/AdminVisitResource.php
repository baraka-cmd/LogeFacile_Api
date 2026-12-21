<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminVisitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $sensitive = $user?->isAdmin()
            || $user?->hasAnyPermission(['admin.visits.view_sensitive_details']);
        $canHistory = $user?->isAdmin()
            || $user?->hasAnyPermission(['admin.visits.view_history']);
        $canDisputes = $user?->isAdmin()
            || $user?->hasAnyPermission(['admin.visit_disputes.view']);
        $listing = $this->listing;
        $participant = fn ($participant, bool $showPhone) => $participant ? [
            'id' => $participant->id,
            'name' => $participant->profile?->full_name ?: $participant->name,
            'phone' => $showPhone ? $participant->profile?->phone : null,
            'account_status' => $participant->account_status ?? null,
            'is_active' => (bool) $participant->is_active,
        ] : null;

        $ownerData = $participant($this->owner, (bool) $sensitive);
        if ($ownerData !== null) {
            $canViewOwnerVerification = $user?->isAdmin()
                || $user?->hasAnyPermission(['admin.owners.verification.view']);
            $verificationLoaded = $canViewOwnerVerification
                && $this->owner->relationLoaded('latestOwnerVerificationCase');
            $verificationCase = $verificationLoaded
                ? $this->owner->getRelation('latestOwnerVerificationCase')
                : null;
            $ownerData['verification_access'] = (bool) $canViewOwnerVerification;
            $ownerData['verification'] = $verificationLoaded
                ? ($verificationCase ? [
                    'status' => $verificationCase->status,
                    'identity_status' => $verificationCase->identity_status,
                    'authority_status' => $verificationCase->authority_status,
                    'submitted_at' => $verificationCase->submitted_at?->toISOString(),
                    'decided_at' => $verificationCase->decided_at?->toISOString(),
                ] : [
                    'status' => 'not_submitted',
                    'identity_status' => 'not_submitted',
                    'authority_status' => 'not_submitted',
                    'submitted_at' => null,
                    'decided_at' => null,
                ])
                : null;
        }

        $data = [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status,
            'no_show_reported_by' => $this->no_show_reported_by,
            'no_show_reason' => $this->no_show_reason,
            'no_show_reported_at' => $this->no_show_reported_at?->toISOString(),
            'requested_at' => $this->created_at?->toISOString(),
            'requested_for' => $this->requested_for?->toISOString(),
            'proposed_for' => $this->proposed_for?->toISOString(),
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'message' => $this->message,
            'rejection_reason' => $this->rejection_reason,
            'cancellation_reason' => $this->cancellation_reason,
            'no_show_by' => $this->no_show_by,
            'no_show_reason' => $this->no_show_reason,
            'listing' => $listing ? [
                'id' => $listing->id, 'title' => $listing->title,
                'photo' => $listing->relationLoaded('image') && $listing->image ? [
                    'url' => $listing->image->url,
                    'mime_type' => $listing->image->mime_type,
                ] : null,
                'property_type' => $listing->property_type,
                'neighborhood' => $listing->neighborhood,
                'province' => $listing->province, 'city' => $listing->city,
                'territory' => $listing->territory, 'commune' => $listing->commune,
                'publication_status' => $listing->status,
                'published_at' => $listing->published_at?->toISOString(),
                'monthly_rent' => $listing->monthly_rent,
                'currency' => $listing->currency, 'bedrooms' => $listing->bedrooms,
                'availability_status' => $listing->availability_status,
                'moderation_status' => $listing->moderation_status ?? null,
            ] : null,
            'tenant' => $participant($this->tenant, (bool) $sensitive),
            'owner' => $ownerData,
            'history_available' => (bool) $canHistory,
            'disputes_available' => (bool) $canDisputes,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];

        if ($canHistory && $this->resource->relationLoaded('histories')) {
            $data['history'] = $this->histories->map(fn ($event) => [
                'id' => $event->id, 'action' => $event->action,
                'old_status' => $event->old_status, 'new_status' => $event->new_status,
                'actor_id' => $event->changed_by,
                'actor_name' => $event->actor?->profile?->full_name ?: $event->actor?->name,
                'source' => $event->changed_by === null ? 'system' :
                    (in_array($event->changed_by, [$this->tenant_id, $this->owner_id], true) ? 'participant' : 'administration'),
                'reason' => $event->reason,
                'correlation_id' => data_get($event->metadata, 'correlation_id'),
                'created_at' => $event->created_at?->toISOString(),
            ])->values();
        }

        if ($canDisputes) {
            $data['disputes'] = $this->disputes->map(fn ($dispute) => [
                'id' => $dispute->id, 'category' => $dispute->category,
                'status' => $dispute->status, 'created_at' => $dispute->created_at?->toISOString(),
            ])->values();
        }

        return $data;
    }
}
