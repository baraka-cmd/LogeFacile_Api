<?php

namespace App\Services\Messaging;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Listing;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConversationService
{
    public function start(User $actor, array $data): Conversation
    {
        $listing = isset($data['listing_id'])
            ? Listing::query()->with('owner')->findOrFail($data['listing_id'])
            : null;
        $visit = isset($data['visit_id'])
            ? Visit::query()->with(['listing', 'owner', 'tenant'])->findOrFail($data['visit_id'])
            : null;

        if ($visit) {
            abort_unless(
                $actor->id === $visit->tenant_id || $actor->id === $visit->owner_id,
                403,
                'Cette visite ne vous appartient pas.',
            );
            if ($listing && $listing->id !== $visit->listing_id) {
                throw ValidationException::withMessages([
                    'listing_id' => ['Le logement ne correspond pas à cette visite.'],
                ]);
            }
            $listing = $visit->listing;
            $tenant = $visit->tenant;
            $owner = $visit->owner;
        } else {
            if (! $actor->isTenant()) {
                abort(403, 'Un propriétaire ne peut contacter un locataire que dans le contexte d’une visite.');
            }
            $tenant = $actor;
            $owner = $listing?->owner;
        }

        if (! $listing || ! $tenant || ! $owner) {
            abort(404, 'Le contexte de contact est introuvable.');
        }

        if ($tenant->id === $owner->id) {
            throw ValidationException::withMessages([
                'listing_id' => ['Vous ne pouvez pas démarrer une conversation avec votre propre compte.'],
            ]);
        }
        if (! $tenant->isTenant() || ! $owner->isOwner()) {
            abort(403, 'La conversation doit relier un locataire et le propriétaire du logement.');
        }
        if (! $owner->is_active || ! $tenant->is_active) {
            abort(403, 'Un compte participant n’est plus actif.');
        }
        if (! $visit && ! $listing->isVisibleInCatalog()) {
            abort(403, 'Ce logement ne peut pas faire l’objet d’un nouveau contact.');
        }

        return DB::transaction(function () use ($actor, $tenant, $owner, $listing, $visit): Conversation {
            $conversation = Conversation::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'owner_id' => $owner->id,
                ],
                ['uuid' => (string) Str::uuid()],
            );

            foreach ([$tenant->id, $owner->id] as $userId) {
                ConversationParticipant::query()->firstOrCreate([
                    'conversation_id' => $conversation->id,
                    'user_id' => $userId,
                ]);
            }

            $participant = $conversation->participants()
                ->where('user_id', $actor->id)
                ->firstOrFail();
            if ($participant->is_archived) {
                $participant->update(['is_archived' => false]);
            }

            if ($listing || $visit) {
                $conversation->update([
                    'context_listing_id' => $listing->id,
                    'context_visit_id' => $visit?->id,
                ]);
            }

            return $this->loadForDisplay($conversation->fresh(), $actor->id);
        });
    }

    public function inbox(
        User $actor,
        array $filters,
    ): LengthAwarePaginator {
        $query = Conversation::query()
            ->whereHas('participants', fn (Builder $builder) => $builder
                ->where('user_id', $actor->id)
                ->where('is_archived', (bool) ($filters['archived'] ?? false)))
            ->with([
                'participants.user.profile',
                'lastMessage.sender.profile',
                'lastMessage.conversation.participants',
                'contextListing',
                'contextVisit',
                'tenant.profile',
                'owner.profile',
            ])
            ->withCount([
                'messages as unread_count' => fn (Builder $builder) => $builder
                    ->where('sender_id', '!=', $actor->id)
                    ->whereRaw(
                        'messages.created_at > COALESCE((SELECT last_read_at FROM conversation_participants WHERE conversation_id = messages.conversation_id AND user_id = ?), ?)',
                        [$actor->id, '1970-01-01 00:00:00'],
                    ),
            ]);

        if (($filters['unread_only'] ?? false) === true) {
            $query->whereHas('messages', fn (Builder $builder) => $builder
                ->where('sender_id', '!=', $actor->id)
                ->whereRaw(
                    'messages.created_at > COALESCE((SELECT last_read_at FROM conversation_participants WHERE conversation_id = messages.conversation_id AND user_id = ?), ?)',
                    [$actor->id, '1970-01-01 00:00:00'],
                ));
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->whereHas('tenant', fn (Builder $userQuery) => $this->matchUser($userQuery, $search))
                    ->orWhereHas('owner', fn (Builder $userQuery) => $this->matchUser($userQuery, $search))
                    ->orWhereHas('messages', fn (Builder $messageQuery) => $messageQuery
                        ->where('body', 'like', '%'.$search.'%'));
            });
        }

        return $query
            ->orderByRaw('COALESCE(last_message_at, conversations.created_at) DESC')
            ->paginate((int) ($filters['per_page'] ?? 20));
    }

    public function loadForDisplay(Conversation $conversation, int $actorId): Conversation
    {
        return $conversation->load([
            'participants.user.profile',
            'lastMessage.sender.profile',
            'lastMessage.conversation.participants',
            'contextListing',
            'contextVisit',
            'tenant.profile',
            'owner.profile',
        ])->loadCount([
            'messages as unread_count' => fn (Builder $builder) => $builder
                ->where('sender_id', '!=', $actorId)
                ->whereRaw(
                    'messages.created_at > COALESCE((SELECT last_read_at FROM conversation_participants WHERE conversation_id = messages.conversation_id AND user_id = ?), ?)',
                    [$actorId, '1970-01-01 00:00:00'],
                ),
        ]);
    }

    public function markRead(Conversation $conversation, User $actor): void
    {
        $conversation->participants()
            ->where('user_id', $actor->id)
            ->update(['last_read_at' => now()]);
    }

    public function updatePersonalState(
        Conversation $conversation,
        User $actor,
        array $data,
    ): ConversationParticipant {
        $participant = $conversation->participants()
            ->where('user_id', $actor->id)
            ->firstOrFail();
        $participant->update($data);

        return $participant->refresh();
    }

    private function matchUser(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $builder) use ($search): void {
            $builder->where('name', 'like', '%'.$search.'%')
                ->orWhereHas('profile', fn (Builder $profileQuery) => $profileQuery
                    ->where('first_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%'));
        });
    }
}
