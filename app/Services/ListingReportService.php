<?php

namespace App\\Services;

use App\\Models\\Listing;
use App\\Models\\ListingReport;
use App\\Models\\User;
use Illuminate\\Contracts\\Pagination\\LengthAwarePaginator;
use Illuminate\\Support\\Facades\\DB;

class ListingReportService
{
    public function create(Listing $listing, User $reporter, array $data): ListingReport
    {
        return DB::transaction(function () use ($listing, $reporter, $data) {
            $lockedListing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedListing->isVisibleInCatalog(), 404, 'Annonce introuvable.');
            abort_if($lockedListing->owner_id === $reporter->id, 403, 'Vous ne pouvez pas signaler votre propre annonce.');

            $duplicate = ListingReport::query()
                ->where('listing_id', $lockedListing->id)
                ->where('reporter_id', $reporter->id)
                ->whereIn('status', ['open', 'in_review'])
                ->exists();

            abort_if($duplicate, 409, 'Vous avez déjà un signalement en cours pour cette annonce.');

            return ListingReport::create([
                'listing_id' => $lockedListing->id,
                'reporter_id' => $reporter->id,
                'reason_code' => $data['reason_code'],
                'description' => $data['description'] ?? null,
                'status' => 'open',
            ]);
        });
    }

    public function paginate(array $filters): LengthAwarePaginator
    {
        return ListingReport::query()
            ->with([
                'listing' => fn ($query) => $query->withTrashed()->select([
                    'id', 'title', 'neighborhood', 'owner_id', 'deleted_at',
                ]),
                'reporter:id,name',
                'assignee:id,name',
                'reviewer:id,name',
            ])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['reason_code'] ?? null, fn ($query, $reason) => $query->where('reason_code', $reason))
            ->when($filters['listing_id'] ?? null, fn ($query, $listingId) => $query->where('listing_id', $listingId))
            ->when($filters['assigned_to'] ?? null, fn ($query, $userId) => $query->where('assigned_to', $userId))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function assignToSelf(ListingReport $report, User $actor): ListingReport
    {
        return DB::transaction(function () use ($report, $actor) {
            $locked = ListingReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($locked->status, ['resolved', 'dismissed'], true), 409, 'Ce signalement est déjà clôturé.');
            abort_if($locked->assigned_to !== null && $locked->assigned_to !== $actor->id, 409, 'Ce signalement est déjà attribué à un autre agent.');

            $locked->forceFill([
                'assigned_to' => $actor->id,
                'status' => 'in_review',
            ])->save();

            return $locked->fresh(['listing', 'reporter:id,name', 'assignee:id,name']);
        });
    }

    public function resolve(
        ListingReport $report,
        User $actor,
        array $data,
        bool $dismiss = false,
    ): ListingReport {
        return DB::transaction(function () use ($report, $actor, $data, $dismiss) {
            $locked = ListingReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($locked->status, ['resolved', 'dismissed'], true), 409, 'Ce signalement a déjà été traité.');
            abort_if($locked->assigned_to !== null && $locked->assigned_to !== $actor->id, 409, 'Ce signalement est attribué à un autre agent.');

            $locked->forceFill([
                'status' => $dismiss ? 'dismissed' : 'resolved',
                'assigned_to' => $locked->assigned_to ?? $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'resolution_code' => $dismiss ? 'dismissed' : $data['resolution_code'],
                'resolution' => $data['resolution'],
                'resolved_at' => now(),
            ])->save();

            return $locked->fresh(['listing', 'reporter:id,name', 'assignee:id,name', 'reviewer:id,name']);
        });
    }
}
