<?php

namespace App\Services\Admin;

use App\Models\Admin\AdminLog;
use App\Models\ListingReview;
use App\Models\ListingReviewModerationEvent;
use App\Models\ListingReviewReport;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdminListingReviewService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /** @param array<string, mixed> $filters */
    public function reviews(array $filters): LengthAwarePaginator
    {
        $query = ListingReview::query()
            ->with([
                'listing' => fn ($builder) => $builder->withTrashed()->with('image'),
                'tenant.profile',
                'owner.profile',
            ])
            ->withCount([
                'reports',
                'reports as open_reports_count' => fn ($builder) => $builder
                    ->whereIn('status', ['open', 'under_review', 'escalated']),
            ]);

        $this->applyReviewFilters($query, $filters);

        match ($filters['sort_by'] ?? 'recent') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'rating_asc' => $query->orderBy('rating')->orderByDesc('created_at')->orderByDesc('id'),
            'rating_desc' => $query->orderByDesc('rating')->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query->paginate(
            (int) ($filters['per_page'] ?? 20),
            ['*'],
            'page',
            (int) ($filters['page'] ?? 1),
        );
    }

    /** @return array<string, int> */
    public function statistics(): array
    {
        $reviews = ListingReview::query();

        return [
            'total_reviews' => (clone $reviews)->count(),
            'published_reviews' => (clone $reviews)->where('status', 'published')->count(),
            'hidden_reviews' => (clone $reviews)->where('status', 'hidden')->count(),
            'pending_reviews' => (clone $reviews)->where('status', 'pending')->count(),
            'reported_reviews' => (clone $reviews)->whereHas('reports')->count(),
            'unreported_reviews' => (clone $reviews)->whereDoesntHave('reports')->count(),
            'negative_reviews' => (clone $reviews)->whereBetween('rating', [1, 2])->count(),
            'recent_reviews' => (clone $reviews)->where('created_at', '>=', now()->subDays(7))->count(),
            'open_reports' => ListingReviewReport::query()
                ->whereIn('status', ['open', 'under_review', 'escalated'])->count(),
            'pending_reports' => ListingReviewReport::query()->where('status', 'open')->count(),
            'under_review_reports' => ListingReviewReport::query()->where('status', 'under_review')->count(),
            'resolved_reports' => ListingReviewReport::query()->where('status', 'resolved')->count(),
            'dismissed_reports' => ListingReviewReport::query()->where('status', 'dismissed')->count(),
            'escalated_reports' => ListingReviewReport::query()->where('status', 'escalated')->count(),
        ];
    }

    public function detail(int $reviewId): ListingReview
    {
        return ListingReview::query()
            ->whereKey($reviewId)
            ->with([
                'listing' => fn ($builder) => $builder->withTrashed()->with(['owner.profile', 'image']),
                'tenant.profile',
                'owner.profile',
                'images',
                'response.owner.profile',
                'response.revisions',
                'reports.reporter.profile',
                'moderationEvents.actor',
                'moderationEvents.report',
            ])
            ->withCount([
                'reports',
                'reports as open_reports_count' => fn ($query) => $query
                    ->whereIn('status', ['open', 'under_review', 'escalated']),
            ])
            ->firstOrFail();
    }

    /** @param array<string, mixed> $filters */
    public function reports(array $filters): LengthAwarePaginator
    {
        $query = ListingReviewReport::query()->with([
            'reporter.profile',
            'moderationEvents.actor.profile',
            'review' => fn ($builder) => $builder->with(['tenant.profile', 'owner.profile']),
            'review.listing' => fn ($builder) => $builder->withTrashed()->with('owner.profile'),
        ]);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['reason'])) {
            $query->where('reason', $filters['reason']);
        }
        if (! empty($filters['listing_id'])) {
            $query->whereHas('review', fn ($builder) => $builder->where('listing_id', $filters['listing_id']));
        }
        if (! empty($filters['owner_id'])) {
            $query->whereHas('review', fn ($builder) => $builder->where('owner_id', $filters['owner_id']));
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->whereHas('review', function ($review) use ($search): void {
                $review->where('content', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('listing', fn ($listing) => $listing->withTrashed()
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('neighborhood', 'like', "%{$search}%"))
                    ->orWhereHas('owner', fn ($owner) => $owner->where('name', 'like', "%{$search}%")
                        ->orWhereHas('profile', fn ($profile) => $profile->where('full_name', 'like', "%{$search}%")));
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate(
            (int) ($filters['per_page'] ?? 20),
            ['*'],
            'page',
            (int) ($filters['page'] ?? 1),
        );
    }

    public function reportDetail(int $reportId): ListingReviewReport
    {
        return ListingReviewReport::query()
            ->with([
                'reporter.profile',
                'moderationEvents.actor.profile',
                'review' => fn ($builder) => $builder->with([
                    'tenant.profile', 'owner.profile', 'images', 'response.owner',
                    'moderationEvents.actor.profile',
                ]),
                'review.listing' => fn ($builder) => $builder->withTrashed()->with(['owner.profile', 'image']),
            ])
            ->findOrFail($reportId);
    }

    public function moderate(
        int $reviewId,
        User $actor,
        string $action,
        string $reasonCode,
        string $adminNote,
    ): ListingReview {
        $result = DB::transaction(function () use ($reviewId, $actor, $action, $reasonCode, $adminNote): array {
            $review = ListingReview::query()->whereKey($reviewId)->lockForUpdate()->firstOrFail();
            $oldStatus = $review->status;
            $newStatus = match ($action) {
                'hide' => 'hidden',
                'restore', 'keep_published' => 'published',
                default => throw new HttpException(422, 'Action de modération inconnue.'),
            };

            if ($action === 'hide' && $oldStatus === 'hidden') {
                throw new HttpException(409, 'Cet avis est déjà masqué.');
            }
            if ($action === 'restore' && $oldStatus !== 'hidden') {
                throw new HttpException(409, 'Seul un avis masqué peut être rétabli.');
            }
            if ($action === 'keep_published' && $oldStatus !== 'published') {
                throw new HttpException(409, 'Cet avis n’est pas actuellement publié ; utilisez le rétablissement si nécessaire.');
            }

            if ($oldStatus !== $newStatus) {
                $review->forceFill(['status' => $newStatus])->save();
            }

            $event = $this->recordEvent(
                $review,
                null,
                $actor,
                $action,
                $oldStatus,
                $newStatus,
                $reasonCode,
                $adminNote,
            );

            if (in_array($action, ['hide', 'restore', 'keep_published'], true)) {
                $this->resolveOutstandingReports($review, $actor, $action, $reasonCode, $adminNote);
            }

            return [$review->fresh(['listing', 'tenant']), $event];
        });

        AdminLog::log(
            $actor,
            'moderate_listing_review',
            'listing_reviews',
            'Décision administrative de modération d’un avis immobilier.',
            ['review_status' => $result[1]->old_status],
            ['review_status' => $result[1]->new_status, 'action' => $action, 'review_id' => $reviewId],
        );

        if (in_array($action, ['hide', 'restore'], true)) {
            try {
                $this->notifications->notifyListingReviewModerated($result[0], $result[0]->status, (int) $result[1]->id);
            } catch (\Throwable $exception) {
                Log::warning('listing_review.moderation_notification_failed', [
                    'review_id' => $result[0]->id,
                    'event_id' => $result[1]->id,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $result[0];
    }

    public function resolveReport(
        int $reportId,
        User $actor,
        string $decision,
        string $reasonCode,
        string $adminNote,
    ): array {
        $result = DB::transaction(function () use ($reportId, $actor, $decision, $reasonCode, $adminNote): array {
            $reportReference = ListingReviewReport::query()->findOrFail($reportId);
            $review = ListingReview::query()
                ->whereKey($reportReference->listing_review_id)
                ->lockForUpdate()
                ->firstOrFail();
            $report = ListingReviewReport::query()->whereKey($reportId)->lockForUpdate()->firstOrFail();

            if (! in_array($report->status, ['open', 'under_review', 'escalated'], true)) {
                throw new HttpException(409, 'Ce signalement a déjà été traité.');
            }

            $oldReviewStatus = $review->status;
            $newReviewStatus = $oldReviewStatus;
            $oldReportStatus = $report->status;
            $reportStatus = $oldReportStatus;
            $resolvedAt = null;

            if ($decision === 'start_review') {
                $reportStatus = 'under_review';
            } elseif ($decision === 'escalate') {
                $reportStatus = 'escalated';
            } elseif ($decision === 'dismiss') {
                $reportStatus = 'dismissed';
                $resolvedAt = now();
            } elseif ($decision === 'hide') {
                $newReviewStatus = 'hidden';
                $reportStatus = 'resolved';
                $resolvedAt = now();
            } elseif ($decision === 'keep') {
                $newReviewStatus = 'published';
                $reportStatus = 'resolved';
                $resolvedAt = now();
            } else {
                throw new HttpException(422, 'Décision de signalement inconnue.');
            }

            if ($newReviewStatus !== $oldReviewStatus) {
                $review->forceFill(['status' => $newReviewStatus])->save();
            }

            $report->forceFill([
                'status' => $reportStatus,
                'admin_note' => $adminNote,
                'resolved_at' => $resolvedAt,
            ])->save();

            $event = $this->recordEvent(
                $review,
                $report,
                $actor,
                match ($decision) {
                    'keep' => 'keep_published',
                    'hide' => 'hide',
                    'dismiss' => 'dismiss_report',
                    'start_review' => 'start_report_review',
                    'escalate' => 'escalate_report',
                },
                $oldReviewStatus,
                $newReviewStatus,
                $reasonCode,
                $adminNote,
            );

            if (in_array($decision, ['hide', 'keep'], true)) {
                $this->resolveOutstandingReports($review, $actor, $decision, $reasonCode, $adminNote, $report->id);
            }

            return [
                'report' => $report->fresh(['reporter.profile', 'moderationEvents.actor.profile']),
                'review' => $review->fresh(['listing', 'tenant']),
                'event' => $event,
                'old_review_status' => $oldReviewStatus,
                'new_review_status' => $review->status,
                'old_report_status' => $oldReportStatus,
                'new_report_status' => $reportStatus,
            ];
        });

        AdminLog::log(
            $actor,
            'resolve_listing_review_report',
            'listing_reviews',
            'Résolution administrative d’un signalement d’avis immobilier.',
            ['review_status' => $result['old_review_status'], 'report_status' => $result['old_report_status']],
            ['review_status' => $result['new_review_status'], 'report_status' => $result['new_report_status'], 'report_id' => $reportId, 'decision' => $decision],
        );

        if (in_array($decision, ['hide', 'keep'], true)) {
            try {
                $this->notifications->notifyListingReviewModerated(
                    $result['review'],
                    $result['review']->status,
                    (int) $result['event']->id,
                );
            } catch (\Throwable $exception) {
                Log::warning('listing_review.report_moderation_notification_failed', [
                    'review_id' => $result['review']->id,
                    'report_id' => $reportId,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $result;
    }

    private function applyReviewFilters($query, array $filters): void
    {
        if (! empty($filters['publication_status'])) {
            $query->where('status', $filters['publication_status']);
        }
        if (array_key_exists('reported', $filters)) {
            filter_var($filters['reported'], FILTER_VALIDATE_BOOLEAN)
                ? $query->whereHas('reports')
                : $query->whereDoesntHave('reports');
        }
        if (! empty($filters['report_status'])) {
            $query->whereHas('reports', fn ($builder) => $builder->where('status', $filters['report_status']));
        }
        if (! empty($filters['rating'])) {
            $query->where('rating', (int) $filters['rating']);
        }
        if (($filters['rating_bucket'] ?? null) === 'negative') {
            $query->whereBetween('rating', [1, 2]);
        } elseif (($filters['rating_bucket'] ?? null) === 'neutral') {
            $query->where('rating', 3);
        } elseif (($filters['rating_bucket'] ?? null) === 'positive') {
            $query->whereBetween('rating', [4, 5]);
        }
        if (! empty($filters['listing_id'])) {
            $query->where('listing_id', (int) $filters['listing_id']);
        }
        if (! empty($filters['owner_id'])) {
            $query->where('owner_id', (int) $filters['owner_id']);
        }
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhereHas('tenant', fn ($tenant) => $tenant->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('listing', fn ($listing) => $listing->withTrashed()
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('neighborhood', 'like', "%{$search}%"))
                    ->orWhereHas('owner', fn ($owner) => $owner->where('name', 'like', "%{$search}%")
                        ->orWhereHas('profile', fn ($profile) => $profile->where('full_name', 'like', "%{$search}%")));
            });
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        if (($filters['period'] ?? null) === 'today') {
            $query->where('created_at', '>=', now()->startOfDay());
        } elseif (($filters['period'] ?? null) === 'week') {
            $query->where('created_at', '>=', now()->startOfWeek());
        } elseif (($filters['period'] ?? null) === 'month') {
            $query->where('created_at', '>=', now()->startOfMonth());
        }
    }

    private function resolveOutstandingReports(
        ListingReview $review,
        User $actor,
        string $decision,
        string $reasonCode,
        string $adminNote,
        ?int $exceptReportId = null,
    ): void {
        $reports = ListingReviewReport::query()
            ->where('listing_review_id', $review->id)
            ->whereIn('status', ['open', 'under_review', 'escalated'])
            ->when($exceptReportId, fn ($query) => $query->where('id', '<>', $exceptReportId))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($reports as $report) {
            $report->forceFill([
                'status' => 'resolved',
                'admin_note' => $adminNote,
                'resolved_at' => now(),
            ])->save();

            $this->recordEvent(
                $review,
                $report,
                $actor,
                'report_closed_by_review_decision',
                $review->status,
                $review->status,
                $reasonCode,
                $adminNote,
            );
        }
    }

    private function recordEvent(
        ListingReview $review,
        ?ListingReviewReport $report,
        User $actor,
        string $action,
        ?string $oldStatus,
        ?string $newStatus,
        ?string $reasonCode,
        ?string $adminNote,
    ): ListingReviewModerationEvent {
        return ListingReviewModerationEvent::create([
            'listing_review_id' => $review->id,
            'listing_review_report_id' => $report?->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'reason_code' => $reasonCode,
            'admin_note' => $adminNote,
            'created_at' => now(),
        ]);
    }
}
