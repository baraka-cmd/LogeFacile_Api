<?php

namespace App\Http\Resources\Api\Owner;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Payload réduit des visites affichées sur le tableau de bord propriétaire.
 * Les coordonnées privées et les messages ne sont pas nécessaires à ces listes.
 */
class OwnerDashboardVisitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $listing = $this->resource->relationLoaded('listing')
            ? $this->resource->listing
            : null;
        $tenant = $this->resource->relationLoaded('tenant')
            ? $this->resource->tenant
            : null;
        $tenantProfile = $tenant && $tenant->relationLoaded('profile')
            ? $tenant->profile
            : null;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'listing' => $listing ? [
                'id' => $listing->id,
                'title' => $listing->title,
                'neighborhood' => $listing->neighborhood,
                'photo_url' => $listing->relationLoaded('image')
                    ? $listing->image?->url
                    : null,
            ] : null,
            'tenant' => $tenant ? [
                'name' => $tenantProfile?->full_name ?: $tenant->name,
            ] : null,
        ];
    }
}
