<?php

namespace App\Http\Resources\Api\Owner;

use App\Http\Resources\Api\Listing\ListingResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OwnerDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $owner = $this->resource['owner'];
        $profile = $owner->profile;

        return [
            'proprietaire' => [
                'nom' => $profile?->full_name ?: $owner->name,
                'telephone' => $profile?->phone,
                'avatar_url' => $profile?->avatar_url,
            ],
            'statistics' => [
                'total_annonces' => (int) $this->resource['statistics']['total_annonces'],
                'logements_disponibles' => (int) $this->resource['statistics']['logements_disponibles'],
                'logements_loues' => (int) $this->resource['statistics']['logements_loues'],
                'annonces_brouillon' => (int) $this->resource['statistics']['annonces_brouillon'],
                'annonces_a_corriger' => (int) $this->resource['statistics']['annonces_a_corriger'],
                'visites_en_attente' => (int) $this->resource['statistics']['visites_en_attente'],
                'visites_aujourdhui' => (int) $this->resource['statistics']['visites_aujourdhui'],
                'visites_a_venir' => (int) $this->resource['statistics']['visites_a_venir'],
                'avis_total' => (int) $this->resource['statistics']['avis_total'],
                'avis_publies' => (int) $this->resource['statistics']['avis_publies'],
                'note_moyenne' => (float) $this->resource['statistics']['note_moyenne'],
                'avis_sans_reponse' => (int) $this->resource['statistics']['avis_sans_reponse'],
            ],
            'dernieres_annonces' => ListingResource::collection(
                $this->resource['recent_listings'],
            )->resolve($request),
            'demandes_en_attente' => OwnerDashboardVisitResource::collection(
                $this->resource['pending_visits'],
            )->resolve($request),
            'visites_aujourdhui' => OwnerDashboardVisitResource::collection(
                $this->resource['today_visits'],
            )->resolve($request),
            'visites_recentes' => OwnerDashboardVisitResource::collection(
                $this->resource['recent_visits'],
            )->resolve($request),
            'prochaines_visites' => OwnerDashboardVisitResource::collection(
                $this->resource['upcoming_visits'],
            )->resolve($request),
            'evolution_visites' => $this->resource['visit_trend'],
            'avis_recents' => $this->resource['recent_reviews']->map(fn ($review) => [
                'id' => $review->id,
                'listing_id' => $review->listing_id,
                'listing_title' => $review->listing?->title,
                'rating' => $review->rating,
                'title' => $review->title,
                'content' => $review->content,
                'created_at' => $review->created_at?->toIso8601String(),
                'tenant_name' => $review->tenant?->profile?->full_name ?: $review->tenant?->name,
            ])->values()->all(),
            'alerts' => $this->resource['alerts'],
            'onboarding' => $this->resource['onboarding'],
        ];
    }
}
