<?php

namespace App\Http\Resources\Api\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ListingReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $listing = $this->listing;
        $tenant = $this->tenant;
        $owner = $this->owner ?: $listing?->owner;
        $mediaAccessAllowed = $this->resource->relationLoaded('images')
            && $request->user() !== null
            && Gate::forUser($request->user())->allows('viewSensitiveData', $this->resource);

        return [
            'id' => $this->id,
            'listing_id' => $this->listing_id,
            'rating' => (int) $this->rating,
            'criteria' => [
                'condition' => $this->condition_rating,
                'listing_accuracy' => $this->listing_accuracy_rating,
                'location' => $this->location_rating,
                'owner_behavior' => $this->owner_behavior_rating,
                'value' => $this->value_rating,
            ],
            'title' => $this->title,
            'content' => $this->content,
            'publication_status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->profile?->full_name ?: $tenant->name,
                'account_status' => $tenant->account_status ?? ($tenant->is_active ? 'active' : 'inactive'),
                'created_at' => $tenant->created_at?->toISOString(),
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->profile?->full_name ?: $owner->name,
                'account_status' => $owner->account_status ?? ($owner->is_active ? 'active' : 'inactive'),
            ] : null,
            'listing' => $listing ? [
                'id' => $listing->id,
                'title' => $listing->title,
                'neighborhood' => $listing->neighborhood,
                'property_type' => $listing->property_type,
                'monthly_rent' => $listing->monthly_rent,
                'currency' => $listing->currency,
                'bedrooms' => $listing->bedrooms,
                'status' => $listing->status,
                'availability_status' => $listing->availability_status,
                'owner_id' => $listing->owner_id,
            ] : null,
            'media_access_allowed' => $mediaAccessAllowed,
            'images' => $this->whenLoaded('images', fn () => $mediaAccessAllowed ? $this->images->map(function ($image): array {
                $available = Storage::disk('local')->exists($image->image_path);

                return [
                    'id' => $image->id,
                    'position' => (int) $image->position,
                    'available' => $available,
                    'url' => $available ? route('listing-review-images.show', ['image' => $image->id]) : null,
                ];
            })->values() : []),
            'owner_response' => $this->whenLoaded('response', fn () => $this->response ? [
                'id' => $this->response->id,
                'content' => $this->response->content,
                'owner_id' => $this->response->owner_id,
                'owner_name' => $this->response->owner?->profile?->full_name ?: $this->response->owner?->name,
                'created_at' => $this->response->created_at?->toISOString(),
                'updated_at' => $this->response->updated_at?->toISOString(),
                'revisions' => $this->response->revisions->map(fn ($revision) => [
                    'owner_id' => $revision->owner_id,
                    'content' => $revision->content,
                    'created_at' => $revision->created_at?->toISOString(),
                ])->values(),
            ] : null),
            'reports_count' => (int) ($this->reports_count ?? $this->reports?->count() ?? 0),
            'open_reports_count' => (int) ($this->open_reports_count ?? 0),
            'reports' => $this->whenLoaded('reports', fn () => $this->reports->map(fn ($report) => [
                'id' => $report->id,
                'reason' => $report->reason,
                'details' => $report->details,
                'status' => $report->status,
                'reporter' => $report->reporter ? [
                    'id' => $report->reporter->id,
                    'name' => $report->reporter->profile?->full_name ?: $report->reporter->name,
                ] : null,
                'admin_note' => $report->admin_note,
                'created_at' => $report->created_at?->toISOString(),
                'resolved_at' => $report->resolved_at?->toISOString(),
            ])->values()),
        ];
    }
}
