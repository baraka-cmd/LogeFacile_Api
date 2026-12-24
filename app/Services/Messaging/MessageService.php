<?php

namespace App\Services\Messaging;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\User;
use App\Models\Visit;
use App\Services\NotificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MessageService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly ConversationService $conversations,
    ) {}

    public function send(
        Conversation $conversation,
        User $sender,
        array $data,
    ): Message {
        $message = DB::transaction(function () use ($conversation, $sender, $data): Message {
            $lockedConversation = Conversation::query()
                ->whereKey($conversation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = $lockedConversation->messages()
                ->where('sender_id', $sender->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                return $existing->load(['sender.profile', 'conversation.participants']);
            }

            [$listing, $visit] = $this->validateContext($lockedConversation, $data);
            $message = $lockedConversation->messages()->create([
                'uuid' => (string) Str::uuid(),
                'sender_id' => $sender->id,
                'body' => trim($data['body']),
                'listing_id' => $listing?->id,
                'visit_id' => $visit?->id,
                'message_type' => 'text',
                'idempotency_key' => $data['idempotency_key'],
            ]);

            $lockedConversation->update([
                'last_message_id' => $message->id,
                'last_message_at' => $message->created_at,
                'context_listing_id' => $listing?->id
                    ?? $lockedConversation->context_listing_id,
                'context_visit_id' => $visit?->id
                    ?? $lockedConversation->context_visit_id,
            ]);

            return $message->load(['sender.profile', 'conversation.participants']);
        });

        // Retry notification delivery even when the idempotent message already exists.
        // NotificationService::createOnce() uses a deduplication key to prevent duplicates.
        $this->notifications->notifyMessageReceived($message);

        return $message;
    }

    public function messages(
        Conversation $conversation,
        array $filters,
    ): array {
        $query = $conversation->messages()
            ->with(['sender.profile', 'conversation.participants'])
            ->orderByDesc('id');

        if (isset($filters['before_id'])) {
            $query->where('id', '<', $filters['before_id']);
        }
        if (isset($filters['search'])) {
            $query->where('body', 'like', '%'.trim($filters['search']).'%');
        }

        $perPage = (int) ($filters['per_page'] ?? 30);
        $batch = $query->limit($perPage + 1)->get();
        $hasMore = $batch->count() > $perPage;
        $messages = $batch->take($perPage)->reverse()->values();

        return [
            'messages' => $messages,
            'next_before_id' => $hasMore ? $messages->first()?->id : null,
            'has_more' => $hasMore,
        ];
    }

    private function validateContext(Conversation $conversation, array $data): array
    {
        $listing = isset($data['listing_id'])
            ? Listing::query()->findOrFail($data['listing_id'])
            : null;
        $visit = isset($data['visit_id'])
            ? Visit::query()->findOrFail($data['visit_id'])
            : null;

        if ($listing && $listing->owner_id !== $conversation->owner_id) {
            throw ValidationException::withMessages([
                'listing_id' => ['Ce logement n’appartient pas au propriétaire de cette conversation.'],
            ]);
        }
        if ($visit && (
            $visit->owner_id !== $conversation->owner_id
            || $visit->tenant_id !== $conversation->tenant_id
        )) {
            throw ValidationException::withMessages([
                'visit_id' => ['Cette visite ne correspond pas aux participants de la conversation.'],
            ]);
        }
        if ($listing && $visit && $listing->id !== $visit->listing_id) {
            throw ValidationException::withMessages([
                'listing_id' => ['Le logement ne correspond pas à cette visite.'],
            ]);
        }
        if ($visit && ! $listing) {
            $listing = $visit->listing;
        }

        return [$listing, $visit];
    }
}
