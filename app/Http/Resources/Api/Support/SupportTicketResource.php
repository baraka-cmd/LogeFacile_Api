<?php

namespace App\Http\Resources\Api\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupportTicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_number' => $this->ticket_number,
            'user_id' => $this->user_id,
            'annonce_id' => $this->annonce_id,
            'subject' => $this->subject,
            'category' => $this->category,
            'category_label' => $this->category_label,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'priority' => $this->priority,
            'priority_label' => $this->priority_label,
            'description' => $this->description,
            'attachment' => $this->attachment_url,
            'resolved_at' => $this->resolved_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'last_reply_at' => $this->last_reply_at?->toISOString(),
            'unread_messages_count' => $this->when(isset($this->unread_admin_messages_count), (int) $this->unread_admin_messages_count),
            'messages_count' => $this->when(isset($this->messages_count), (int) $this->messages_count),
            'listing' => $this->whenLoaded('listing', fn () => $this->listing ? [
                'id' => $this->listing->id,
                'title' => $this->listing->title,
                'neighborhood' => $this->listing->neighborhood,
                'status' => $this->listing->status,
            ] : null),
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ] : null),
            'messages' => TicketMessageResource::collection($this->whenLoaded('messages')),
            'last_message' => $this->whenLoaded('latestMessage', fn () => $this->latestMessage ? new TicketMessageResource($this->latestMessage) : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    protected function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'listing_problem' => 'Problème avec une annonce',
            'fraud_suspicion' => 'Suspicion de fraude',
            'owner_problem' => 'Problème avec un propriétaire',
            'visit_problem' => 'Problème concernant une visite',
            'account_problem' => 'Problème de compte',
            'favorite_problem' => 'Problème avec les favoris',
            'technical_problem' => 'Problème technique',
            'other' => 'Autre',
            default => 'Question générale',
        };
    }

    protected function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'open' => 'Ouvert',
            'pending' => 'En attente de traitement',
            'in_progress' => 'En cours',
            'waiting_user' => 'En attente de votre réponse',
            'resolved' => 'Résolu',
            'closed' => 'Fermé',
            'reopened' => 'Rouvert',
            default => 'Ouvert',
        };
    }

    protected function getPriorityLabelAttribute(): string
    {
        return match ($this->priority) {
            'low' => 'Basse',
            'medium' => 'Moyenne',
            'high' => 'Haute',
            'urgent' => 'Urgente',
            default => 'Moyenne',
        };
    }

    protected function getAttachmentUrlAttribute(): ?string
    {
        return empty($this->attachment) ? null : url("/api/v1/support/tickets/{$this->id}/attachment");
    }

    public function with(Request $request): array
    {
        return ['success' => true];
    }
}
