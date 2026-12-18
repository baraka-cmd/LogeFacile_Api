<?php

namespace App\Http\Resources\Api\Messaging;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $conversation = $this->resource->relationLoaded('conversation')
            ? $this->resource->conversation
            : null;
        $sender = $this->resource->relationLoaded('sender')
            ? $this->resource->sender
            : null;
        $senderRole = $conversation
            ? ($conversation->owner_id === $this->sender_id ? 'owner' : 'tenant')
            : null;
        $recipientReadAt = $conversation?->relationLoaded('participants')
            ? $conversation->participants
                ->firstWhere('user_id', '!=', $this->sender_id)
                ?->last_read_at
            : null;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'conversation_uuid' => $conversation?->uuid,
            'sender' => $sender ? [
                'id' => $sender->id,
                'name' => $sender->profile?->full_name ?: $sender->name,
                'avatar_url' => $sender->profile?->avatar_url,
                'role' => $senderRole,
            ] : null,
            'body' => $this->body,
            'message_type' => $this->message_type,
            'status' => $recipientReadAt && $this->created_at
                && $recipientReadAt->greaterThanOrEqualTo($this->created_at)
                    ? 'read'
                    : 'sent',
            'listing_id' => $this->listing_id,
            'visit_id' => $this->visit_id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
