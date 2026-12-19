<?php

namespace App\Http\Resources\Api\Messaging;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $participant = $actor ? $this->resource->otherParticipant($actor->id) : null;
        $profile = $participant?->profile;
        $isOwnerActor = $actor?->id === $this->owner_id;
        $phone = $isOwnerActor
            ? $profile?->phone
            : ($profile?->contact_phone_visible ? $profile?->public_phone : null);
        $participantRole = $participant?->id === $this->owner_id ? 'owner' : 'tenant';
        $currentParticipant = $actor
            ? $this->participants->firstWhere('user_id', $actor->id)
            : null;
        $contextListing = $this->contextListing;
        $contextVisit = $this->contextVisit;

        return [
            'uuid' => $this->uuid,
            'participant' => $participant ? [
                'id' => $participant->id,
                'name' => $profile?->full_name ?: $participant->name,
                'role' => $participantRole,
                'avatar' => $profile?->avatar_url,
                'phone' => $phone,
                'email' => $participant->email_verified_at
                    ? $participant->email
                    : null,
            ] : null,
            'last_message' => $this->lastMessage
                ? new MessageResource($this->lastMessage)
                : null,
            'unread_count' => (int) ($this->unread_count ?? 0),
            'context' => $contextListing || $contextVisit ? [
                'listing_id' => $contextListing?->id,
                'title' => $contextListing?->title,
                'visit_id' => $contextVisit?->id,
                'visit_reference' => $contextVisit?->reference,
            ] : null,
            'last_message_at' => $this->last_message_at?->toISOString(),
            'is_archived' => (bool) $currentParticipant?->is_archived,
            'is_muted' => (bool) $currentParticipant?->is_muted,
        ];
    }
}
