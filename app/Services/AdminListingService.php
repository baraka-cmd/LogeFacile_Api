<?php

namespace App\Services;

use App\Models\Admin\AdminLog;
use App\Models\Listing;
use App\Models\ListingModerationEvent;
use App\Models\ListingReport;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminListingService
{
    public function __construct(
        private readonly VisitService $visits,
        private readonly NotificationService $notifications,
    )
    {
    }

    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Listing::withTrashed()
            ->with(['owner.profile', 'owner.latestOwnerVerificationCase', 'image'])
            ->withCount([
                'reports as open_reports_count' => fn ($reports) => $reports->whereIn('status', ['open', 'in_review']),
                'reports as reports_count',
            ]);

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', '%'.$search.'%')
                    ->orWhere('neighborhood', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('property_type', 'like', '%'.$search.'%')
                    ->orWhereHas('owner', fn ($owner) => $owner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'));
            });
        }

        if (($filters['lifecycle_status'] ?? null) === 'active') {
            $query->whereNull('deleted_at');
        } elseif (($filters['lifecycle_status'] ?? null) === 'archived') {
            $query->whereNotNull('deleted_at');
        }

        if (! empty($filters['publication_status'])) {
            $query->where('status', $filters['publication_status']);
        } elseif (! empty($filters['status'])) {
            if ($filters['status'] === 'rented') {
                $query->where('availability_status', 'rented');
            } else {
                $query->where('status', $filters['status']);
            }
        }

        foreach (['availability_status', 'moderation_status', 'owner_id', 'neighborhood', 'property_type'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (! empty($filters['owner_search'])) {
            $ownerSearch = trim($filters['owner_search']);
            $query->where(function ($builder) use ($ownerSearch) {
                $builder->whereHas('owner', fn ($owner) => $owner
                    ->where('name', 'like', '%'.$ownerSearch.'%')
                    ->orWhere('email', 'like', '%'.$ownerSearch.'%'));
                if (ctype_digit($ownerSearch)) {
                    $builder->orWhere('owner_id', (int) $ownerSearch);
                }
            });
        }

        if (! empty($filters['report_status'])) {
            $query->whereHas('reports', fn ($reports) => $reports->where('status', $filters['report_status']));
        }

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
        if (($filters['sort'] ?? null) === 'monthly_rent') {
            $query->where('currency', $filters['currency']);
        }

        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';

        return $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'desc')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();
    }

    public function statistics(): array
    {
        $listings = Listing::withTrashed();

        return [
            'total' => (clone $listings)->count(),
            'active' => (clone $listings)->whereNull('deleted_at')->count(),
            'archived' => (clone $listings)->whereNotNull('deleted_at')->count(),
            'drafts' => (clone $listings)->whereNull('deleted_at')->where('status', 'draft')->count(),
            'published' => (clone $listings)->whereNull('deleted_at')->where('status', 'published')->count(),
            'available' => (clone $listings)->whereNull('deleted_at')->where('availability_status', 'available')->count(),
            'rented' => (clone $listings)->whereNull('deleted_at')->where('availability_status', 'rented')->count(),
            'pending' => (clone $listings)->whereNull('deleted_at')->where('moderation_status', 'pending')->count(),
            'legacy_unreviewed' => (clone $listings)->whereNull('deleted_at')->where('moderation_status', 'normal')->count(),
            'compliant' => (clone $listings)->whereNull('deleted_at')->whereIn('moderation_status', ['compliant', 'reinstated'])->count(),
            'flagged' => (clone $listings)->whereNull('deleted_at')->where('moderation_status', 'flagged')->count(),
            'under_review' => (clone $listings)->whereNull('deleted_at')->where('moderation_status', 'under_review')->count(),
            'removed' => (clone $listings)->whereNull('deleted_at')->where('moderation_status', 'removed')->count(),
            'open_reports' => ListingReport::query()->whereIn('status', ['open', 'in_review'])->count(),
        ];
    }

    public function findForAdmin(int $listingId): Listing
    {
        return Listing::withTrashed()->findOrFail($listingId);
    }

    public function findActiveForModeration(int $listingId): Listing
    {
        return Listing::query()->findOrFail($listingId);
    }

    public function detail(Listing $listing): Listing
    {
        return Listing::withTrashed()
            ->with([
                'owner.profile',
                'owner.latestOwnerVerificationCase',
                'images',
            ])
            ->withCount([
                'visits as visits_total',
                'visits as visits_pending' => fn ($visits) => $visits->whereIn('status', [
                    'pending', 'awaiting_tenant_confirmation', 'reschedule_pending',
                ]),
                'visits as visits_confirmed' => fn ($visits) => $visits->where('status', 'confirmed'),
                'visits as visits_completed' => fn ($visits) => $visits->where('status', 'completed'),
                'visits as visits_cancelled' => fn ($visits) => $visits->where('status', 'cancelled'),
                'visits as visits_disputed' => fn ($visits) => $visits->whereHas('disputes', fn ($disputes) => $disputes
                    ->whereIn('status', ['open', 'under_review', 'awaiting_response', 'awaiting_evidence', 'escalated'])),
                'reviews as reviews_count' => fn ($reviews) => $reviews->where('status', 'published'),
                'reviews as reviews_hidden_count' => fn ($reviews) => $reviews->where('status', 'hidden'),
                'reviews as reviews_reported_count' => fn ($reviews) => $reviews->whereHas('reports', fn ($reports) => $reports
                    ->whereIn('status', ['open', 'under_review', 'escalated'])),
                'reports as reports_count',
                'reports as open_reports_count' => fn ($reports) => $reports->whereIn('status', ['open', 'in_review']),
            ])
            ->withAvg(['reviews as reviews_average' => fn ($reviews) => $reviews->where('status', 'published')], 'rating')
            ->whereKey($listing->id)
            ->firstOrFail();
    }

    public function moderate(Listing $listing, array $data, User $admin): Listing
    {
        return DB::transaction(function () use ($listing, $data, $admin): Listing {
            $locked = Listing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            $current = (string) $locked->moderation_status;
            $action = $data['action'];
            $target = match ($action) {
                'mark_compliant' => 'compliant',
                'flag' => 'flagged',
                'start_review' => 'under_review',
                'remove' => 'removed',
                'reinstate' => 'reinstated',
            };

            $allowedFrom = match ($action) {
                'mark_compliant' => ['normal', 'pending', 'flagged', 'under_review', 'reinstated'],
                'flag' => ['normal', 'pending', 'compliant', 'under_review', 'reinstated'],
                'start_review' => ['normal', 'pending', 'compliant', 'flagged', 'reinstated'],
                'remove' => ['normal', 'pending', 'compliant', 'flagged', 'under_review', 'reinstated'],
                'reinstate' => ['removed'],
            };

            abort_unless(
                in_array($current, $allowedFrom, true),
                409,
                'Cette transition de modération n’est pas autorisée depuis l’état actuel.',
            );

            $reportIds = $data['report_ids'] ?? [];
            $reports = collect();
            if ($reportIds !== []) {
                $reports = ListingReport::query()
                    ->where('listing_id', $locked->id)
                    ->whereIn('id', $reportIds)
                    ->whereIn('status', ['open', 'in_review'])
                    ->lockForUpdate()
                    ->get();

                abort_unless(
                    $reports->count() === count(array_unique($reportIds)),
                    422,
                    'Un ou plusieurs signalements ne sont pas ouverts pour cette annonce.',
                );
            }

            $oldValues = [
                'publication_status' => $locked->status,
                'availability_status' => $locked->availability_status,
                'moderation_status' => $locked->moderation_status,
                'moderation_reason' => $locked->moderation_reason,
            ];

            $locked->forceFill([
                'moderation_status' => $target,
                'moderation_reason' => trim($data['reason']),
                'moderated_at' => now(),
                'moderated_by' => $admin->id,
            ])->save();

            if ($reports->isNotEmpty() && in_array($action, ['mark_compliant', 'remove'], true)) {
                foreach ($reports as $report) {
                    $report->forceFill([
                        'status' => 'resolved',
                        'reviewed_by' => $admin->id,
                        'reviewed_at' => now(),
                        'resolution_code' => 'moderation_applied',
                        'resolution' => trim($data['reason']),
                        'resolved_at' => now(),
                    ])->save();
                }
            } elseif ($reports->isNotEmpty()) {
                foreach ($reports as $report) {
                    $report->forceFill([
                        'status' => 'in_review',
                        'assigned_to' => $report->assigned_to ?? $admin->id,
                    ])->save();
                }
            }

            $newValues = [
                'publication_status' => $locked->status,
                'availability_status' => $locked->availability_status,
                'moderation_status' => $locked->moderation_status,
                'moderation_reason' => $locked->moderation_reason,
            ];

            $event = ListingModerationEvent::create([
                'listing_id' => $locked->id,
                'actor_id' => $admin->id,
                'action' => $action,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'reason_code' => $data['reason_code'],
                'reason' => trim($data['reason']),
                'metadata' => [
                    'removal_scope' => $data['removal_scope'] ?? null,
                    'report_ids' => $reportIds,
                ],
            ]);

            if ($action === 'remove') {
                $this->visits->cancelForListingModeration(
                    $locked,
                    $admin,
                    trim($data['reason']),
                    ($data['removal_scope'] ?? 'temporary') === 'permanent',
                );
            }

            $this->notifications->notifyOwnerModerationDecision($locked, $action, $event->id);

            AdminLog::create([
                'user_id' => $admin->id,
                'action' => 'moderate_listing_'.$action,
                'module' => 'listings',
                'description' => 'Décision de modération immobilière : '.$action,
                'target_type' => Listing::class,
                'target_id' => (string) $locked->id,
                'old_data' => $oldValues,
                'new_data' => $newValues,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'url' => request()->fullUrl(),
                'method' => request()->method(),
                'is_successful' => true,
            ]);

            return $this->detail($locked);
        });
    }

    public function history(Listing $listing): LengthAwarePaginator
    {
        return ListingModerationEvent::query()
            ->with('actor:id,name')
            ->where('listing_id', $listing->id)
            ->latest('id')
            ->paginate(20);
    }

    public function reports(Listing $listing): LengthAwarePaginator
    {
        return ListingReport::query()
            ->with(['reporter:id,name', 'assignee:id,name', 'reviewer:id,name'])
            ->where('listing_id', $listing->id)
            ->latest('id')
            ->paginate(20);
    }
}
