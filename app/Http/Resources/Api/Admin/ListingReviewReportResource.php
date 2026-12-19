<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingReviewReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'details' => $this->details,
            'status' => $this->status,
            'admin_note' => $this->admin_note,
            'created_at' => $this->created_at?->toISOString(),
            'resolved_at' => $this->resolved_at?->toISOString(),
            'latest_decision' => $this->whenLoaded('moderationEvents', function (): ?array {
                $event = $this->moderationEvents
                    ->where('action', '!=', 'report_submitted')
                    ->last();

                if ($event === null) {
                    return null;
                }

                return [
                    'action' => $event->action,
                    'old_status' => $event->old_status,
                    'new_status' => $event->new_status,
                    'reason_code' => $event->reason_code,
                    'admin_note' => $event->admin_note,
                    'agent_name' => $event->actor?->profile?->full_name ?: $event->actor?->name,
                    'created_at' => $event->created_at?->toISOString(),
                ];
            }),
            'reporter' => $this->reporter ? [
                'id' => $this->reporter->id,
                'name' => $this->reporter->profile?->full_name ?: $this->reporter->name,
            ] : null,
            'review' => $this->review ? [
                'id' => $this->review->id,
                'rating' => (int) $this->review->rating,
                'title' => $this->review->title,
                'content_excerpt' => mb_substr($this->review->content, 0, 220),
                'publication_status' => $this->review->status,
                'listing_id' => $this->review->listing_id,
                'tenant_name' => $this->review->tenant?->profile?->full_name ?: $this->review->tenant?->name,
                'owner_name' => $this->review->owner?->profile?->full_name ?: $this->review->owner?->name,
                'listing' => $this->review->listing ? [
                    'id' => $this->review->listing->id,
                    'title' => $this->review->listing->title,
                    'neighborhood' => $this->review->listing->neighborhood,
                ] : null,
            ] : null,
        ];
    }
}
