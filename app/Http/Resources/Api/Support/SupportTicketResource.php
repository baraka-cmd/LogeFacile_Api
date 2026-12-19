<?php

namespace App\Http\Resources\Api\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupportTicketResource extends JsonResource
{
    /**
     * Transformer la ressource en tableau.
     *
     * @param Request $request
     * @return array<string, mixed>
     */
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

            // Champ correspondant à support_tickets.description
            'description' => $this->description,

            'attachment' => $this->attachment_url,

            'resolved_at' => $this->resolved_at?->format('Y-m-d H:i:s'),
            'closed_at' => $this->closed_at?->format('Y-m-d H:i:s'),
            'last_reply_at' => $this->last_reply_at?->format('Y-m-d H:i:s'),

            'unread_messages_count' => $this->when(
                isset($this->unread_admin_messages_count),
                (int) $this->unread_admin_messages_count
            ),

            'messages_count' => $this->when(
                isset($this->messages_count),
                $this->messages_count
            ),

            'listing' => $this->whenLoaded('listing', function () {
                return [
                    'id' => $this->listing?->id,
                    'title' => $this->listing?->title,
                    'neighborhood' => $this->listing?->neighborhood,
                    'status' => $this->listing?->status,
                ];
            }),
            'visit' => $this->whenLoaded('visit', function () {
                return $this->visit ? [
                    'id' => $this->visit->id,
                    'reference' => $this->visit->reference,
                    'status' => $this->visit->status,
                    'scheduled_at' => $this->visit->scheduled_at?->toISOString(),
                    'listing' => $this->visit->listing ? [
                        'id' => $this->visit->listing->id,
                        'title' => $this->visit->listing->title,
                    ] : null,
                ] : null;
            }),

            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user?->id,
                    'name' => $this->user?->name,
                    'email' => $this->user?->email,
                ];
            }),

            'messages' => TicketMessageResource::collection(
                $this->whenLoaded('messages')
            ),

            'last_message' => $this->whenLoaded('latestMessage', function () {
                return $this->latestMessage
                    ? new TicketMessageResource($this->latestMessage)
                    : null;
            }),

            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Label de la catégorie.
     */
    protected function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'listing_problem' => 'Problème avec une annonce',
            'fraud_suspicion' => 'Suspicion d’arnaque',
            'owner_problem' => 'Problème avec un propriétaire ou un locataire',
            'visit_problem' => 'Problème concernant une visite',
            'account_problem' => 'Problème de compte',
            'favorite_problem' => 'Problème avec les favoris',
            'technical_problem' => 'Problème technique',
            'other' => 'Autre',
            default => 'Question générale',
        };
    }

    /**
     * Label du statut.
     */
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

    /**
     * Label de la priorité.
     */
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

    /**
     * URL de la pièce jointe.
     */
    protected function getAttachmentUrlAttribute(): ?string
    {
        if (empty($this->attachment)) {
            return null;
        }

        return url("/api/v1/support/tickets/{$this->id}/attachment");
    }

    /**
     * Ajouter des métadonnées à la réponse.
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function with(Request $request): array
    {
        return [
            'success' => true,
        ];
    }
}