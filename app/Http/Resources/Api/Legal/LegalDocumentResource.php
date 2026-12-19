<?php

namespace App\Http\Resources\Api\Legal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LegalDocumentResource extends JsonResource
{
    /**
     * Transformer la ressource en tableau.
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = Auth::guard('sanctum')->user();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'type' => $this->type,
            'audience' => $this->audience ?? 'all',
            'requires_acceptance' => (bool) $this->requires_acceptance,
            'type_label' => $this->type_label,
            'content' => $this->content,
            'version' => $this->version,
            'is_accepted' => $user !== null && DB::table('legal_document_acceptances')
                ->where('user_id', $user->id)
                ->where('legal_document_id', $this->id)
                ->where('version', $this->version)
                ->exists(),
            'published_at' => $this->published_at?->toIso8601String(),
            'effective_at' => $this->effective_at?->toIso8601String(),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Label du type de document.
     */
    protected function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'terms_conditions' => 'Conditions d\'utilisation',
            'privacy_policy' => 'Politique de confidentialité',
            'refund_policy' => 'Politique de remboursement',
            'shipping_policy' => 'Politique de livraison',
            'listing_rules' => 'Règles de publication des annonces',
            'visit_rules' => 'Règles relatives aux visites',
            'review_rules' => 'Règles relatives aux avis',
            'moderation_policy' => 'Politique de modération',
            'owner_verification_policy' => 'Politique de vérification des propriétaires',
            'about' => 'À propos',
            'other' => 'Autre',
            default => 'Document',
        };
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