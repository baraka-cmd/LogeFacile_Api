<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\Support\SupportTicket;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class AdminDashboardService
{
    private const VISIT_STATUSES = [
        'pending',
        'awaiting_tenant_confirmation',
        'reschedule_pending',
        'confirmed',
        'rejected',
        'cancelled',
        'completed',
        'no_show',
        'expired',
    ];

    public function dashboard(array $filters, User $actor): array
    {
        $timezone = $filters['timezone'];
        [$start, $end] = $this->periodBounds($filters, $timezone);
        $granularity = $start->diffInDays($end) > 100 ? 'month' : 'day';
        $startUtc = $start->setTimezone('UTC')->toDateTimeString();
        $endUtc = $end->setTimezone('UTC')->toDateTimeString();

        $isAdmin = $actor->isAdmin();
        $canUsers = $isAdmin || $actor->hasPermission('admin.users.view');
        $canListings = $isAdmin || $actor->hasPermission('admin.listings.view');
        $canVisits = $isAdmin || $actor->hasPermission('admin.visits.view');
        $canReviews = $isAdmin || $actor->hasPermission('admin.listing_reviews.view');
        $canSupport = $isAdmin || $actor->hasPermission('admin.support.view');

        $statistics = [];
        if ($canUsers) {
            $statistics += [
                'total_utilisateurs' => User::query()->count(),
                'total_proprietaires' => User::query()
                    ->whereHas('roles', fn (Builder $query) => $query->where('roles.name', 'owner')->where('roles.is_active', true))
                    ->count(),
                'total_locataires' => User::query()
                    ->whereHas('roles', fn (Builder $query) => $query->where('roles.name', 'tenant')->where('roles.is_active', true))
                    ->count(),
            ];
        }
        if ($canListings) {
            $published = Listing::query()
                ->where('status', 'published')
                ->where('moderation_status', 'normal');

            $statistics += [
                'total_annonces' => Listing::query()->count(),
                'annonces_publiees' => (clone $published)->count(),
                'logements_disponibles' => (clone $published)
                    ->where('availability_status', 'available')->count(),
                'logements_loues' => (clone $published)
                    ->where('availability_status', 'rented')->count(),
                'annonces_retirees' => Listing::query()
                    ->where('moderation_status', 'removed')->count(),
                'annonces_brouillons' => Listing::query()->where('status', 'draft')->count(),
                'annonces_en_attente_moderation' => Listing::query()
                    ->where('moderation_status', 'pending')->count(),
                'annonces_signalees' => Listing::query()->where('moderation_status', 'flagged')->count(),
            ];
        }

        $periodStatistics = [];
        $charts = [];
        $distributions = [];
        if ($canUsers) {
            $owners = fn () => User::query()->whereHas(
                'roles',
                fn (Builder $query) => $query->where('roles.name', 'owner')->where('roles.is_active', true),
            );
            $tenants = fn () => User::query()->whereHas(
                'roles',
                fn (Builder $query) => $query->where('roles.name', 'tenant')->where('roles.is_active', true),
            );

            $periodStatistics['inscriptions'] = [
                'total' => User::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
                'proprietaires' => $owners()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
                'locataires' => $tenants()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
            ];

            $allUsers = $this->bucketCounts(User::query(), 'created_at', $start, $end, $timezone);
            $ownerUsers = $this->bucketCounts($owners(), 'created_at', $start, $end, $timezone);
            $tenantUsers = $this->bucketCounts($tenants(), 'created_at', $start, $end, $timezone);
            $charts['inscriptions'] = $this->combineSeries($allUsers, [
                'total' => $allUsers,
                'proprietaires' => $ownerUsers,
                'locataires' => $tenantUsers,
            ]);
        }

        if ($canListings) {
            $periodStatistics['annonces'] = [
                'creees' => Listing::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
                // published_at est l'horodatage de publication réel ; aucune reconstitution du stock historique.
                'publiees' => Listing::query()->whereNotNull('published_at')
                    ->where('published_at', '>=', $startUtc)->where('published_at', '<', $endUtc)->count(),
            ];

            $charts['publications_annonces'] = $this->series(
                $this->bucketCounts(
                    Listing::query()->whereNotNull('published_at'),
                    'published_at',
                    $start,
                    $end,
                    $timezone,
                ),
                $start,
                $end,
            );

            $distributions['quartiers'] = Listing::query()
                ->where('status', 'published')
                ->where('moderation_status', 'normal')
                ->whereNotNull('neighborhood')
                ->whereRaw("TRIM(neighborhood) <> ''")
                ->selectRaw('MIN(TRIM(neighborhood)) as label, COUNT(*) as total')
                ->groupByRaw('LOWER(TRIM(neighborhood))')
                ->orderByDesc('total')
                ->limit(8)
                ->get()
                ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->total])
                ->values()
                ->all();

            $distributions['types_logements'] = Listing::query()
                ->where('status', 'published')
                ->where('moderation_status', 'normal')
                ->whereNotNull('property_type')
                ->selectRaw('property_type as label, COUNT(*) as total')
                ->groupBy('property_type')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row) => [
                    'label' => match ((string) $row->label) {
                        'apartment' => 'Appartement',
                        'house' => 'Maison',
                        'studio' => 'Studio',
                        'villa' => 'Villa',
                        default => ucfirst((string) $row->label),
                    },
                    'count' => (int) $row->total,
                ])
                ->values()
                ->all();
        }

        $visits = [];
        if ($canVisits) {
            $visitCounts = Visit::query()
                ->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)
                ->selectRaw('status, COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status');

            $visits = [
                'created' => Visit::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
                'by_status' => collect(self::VISIT_STATUSES)
                    ->mapWithKeys(fn (string $status) => [$status => (int) ($visitCounts[$status] ?? 0)])
                    ->all(),
            ];

            $charts['visites_creees'] = $this->series(
                $this->bucketCounts(Visit::query(), 'created_at', $start, $end, $timezone),
                $start,
                $end,
            );
            $distributions['visites_par_statut'] = collect(self::VISIT_STATUSES)
                ->map(fn (string $status) => [
                    'label' => match ($status) {
                        'pending' => 'En attente du propriétaire',
                        'awaiting_tenant_confirmation' => 'Confirmation du locataire',
                        'reschedule_pending' => 'Report en attente',
                        'confirmed' => 'Confirmées',
                        'rejected' => 'Refusées',
                        'cancelled' => 'Annulées',
                        'completed' => 'Terminées',
                        'no_show' => 'Absence déclarée',
                        'expired' => 'Expirées',
                        default => $status,
                    },
                    'count' => (int) ($visitCounts[$status] ?? 0),
                ])
                ->values()
                ->all();
            $periodStatistics['visites'] = ['creees' => $visits['created']];
        }

        $reviews = [];
        if ($canReviews) {
            $reviews = [
                'publies' => ListingReview::query()
                    ->where('status', 'published')
                    ->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
                'signalements_ouverts' => ListingReviewReport::query()
                    ->where('status', 'open')
                    ->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
            ];
            $periodStatistics['avis'] = [
                'crees' => ListingReview::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
                'signalements_crees' => ListingReviewReport::query()
                    ->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
            ];
            $charts['avis_crees'] = $this->series(
                $this->bucketCounts(ListingReview::query(), 'created_at', $start, $end, $timezone),
                $start,
                $end,
            );
            $charts['signalements_avis'] = $this->series(
                $this->bucketCounts(ListingReviewReport::query(), 'created_at', $start, $end, $timezone),
                $start,
                $end,
            );
        }

        $support = [];
        if ($canSupport) {
            // Une file « ouverte » représente le travail encore actif, indépendamment
            // de la date de création du ticket sélectionnée dans les graphiques.
            $activeStatuses = ['open', 'pending', 'reopened'];
            $activeTickets = SupportTicket::query()->whereIn('status', $activeStatuses);
            $support = [
                'ouverts' => (clone $activeTickets)->count(),
                'urgents' => (clone $activeTickets)->where('priority', 'urgent')->count(),
            ];
            $periodStatistics['support'] = [
                'crees' => SupportTicket::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count(),
            ];
            $charts['tickets_support_crees'] = $this->series(
                $this->bucketCounts(SupportTicket::query(), 'created_at', $start, $end, $timezone),
                $start,
                $end,
            );
        }

        $activity = $this->recentActivity(
            $startUtc,
            $endUtc,
            (int) $filters['activity_page'],
            (int) $filters['activity_per_page'],
            $canUsers,
            $canListings,
            $canVisits,
            $canReviews,
            $canSupport,
        );

        $unavailableMetrics = [];
        if ($canUsers) {
            $unavailableMetrics['owners_pending_verification'] = 'owner_verification_workflow_not_available';
            $unavailableMetrics['account_suspension_history'] = 'account_suspension_history_not_available';
        }
        if ($canVisits) {
            $unavailableMetrics['visits_disputed'] = 'visit_dispute_workflow_not_available';
        }
        if ($isAdmin || $actor->hasAnyPermission(['admin.notifications.view', 'admin.notifications.manage'])) {
            $unavailableMetrics['admin_notifications_pending'] = 'admin_notification_inbox_not_available';
        }
        if ($canListings) {
            $unavailableMetrics['available_homes_historical'] = 'listing_availability_history_not_available';
            $unavailableMetrics['listing_publication_history'] = 'listing_published_at_is_not_a_complete_publication_event_log';
        }
        if ($canReviews) {
            $unavailableMetrics['review_publication_history'] = 'review_published_at_not_available';
        }

        return [
            'period' => [
                'key' => $filters['period'],
                'timezone' => $timezone,
                'from' => $start->toIso8601String(),
                'to' => $end->subSecond()->toIso8601String(),
                'to_exclusive' => $end->toIso8601String(),
                'granularity' => $granularity,
            ],
            'permissions' => [
                'users' => $canUsers,
                'listings' => $canListings,
                'visits' => $canVisits,
                'reviews' => $canReviews,
                'support' => $canSupport,
            ],
            'statistics' => $statistics,
            'period_statistics' => $periodStatistics,
            'visits' => $visits,
            'reviews' => $reviews,
            'support' => $support,
            'charts' => $charts,
            'distributions' => $distributions,
            'recent_activity' => $activity,
            // Owner KYC et notifications administratives ne sont pas simulés :
            // aucun workflow immobilier ou état de boîte de réception dédié n'est présent.
            'unavailable_metrics' => $unavailableMetrics,
        ];
    }

    private function periodBounds(array $filters, string $timezone): array
    {
        $now = CarbonImmutable::now($timezone);

        return match ($filters['period']) {
            '7d' => [$now->startOfDay()->subDays(6), $now->startOfDay()->addDay()],
            '90d' => [$now->startOfDay()->subDays(89), $now->startOfDay()->addDay()],
            '12m' => [$now->startOfMonth()->subMonths(11), $now->startOfMonth()->addMonth()],
            'custom' => [
                CarbonImmutable::parse($filters['from'], $timezone)->startOfDay(),
                CarbonImmutable::parse($filters['to'], $timezone)->startOfDay()->addDay(),
            ],
            default => [$now->startOfDay()->subDays(29), $now->startOfDay()->addDay()],
        };
    }

    /**
     * @return array<string, int>
     */
    private function bucketCounts(
        Builder $query,
        string $column,
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $timezone,
    ): array {
        $granularity = $start->diffInDays($end) > 100 ? 'month' : 'day';
        $counts = [];
        foreach ($this->bucketDefinitions($start, $end, $granularity) as $bucket) {
            $counts[$bucket['key']] = 0;
        }

        $sourceTimezone = (string) config('app.timezone', 'UTC');
        foreach ($query->select([$column])
            ->where($column, '>=', $start->setTimezone('UTC')->toDateTimeString())
            ->where($column, '<', $end->setTimezone('UTC')->toDateTimeString())
            ->orderBy($column)->cursor() as $row) {
            $date = CarbonImmutable::parse($row->{$column}, $sourceTimezone)->setTimezone($timezone);
            $key = $granularity === 'month' ? $date->format('Y-m') : $date->format('Y-m-d');
            if (array_key_exists($key, $counts)) {
                $counts[$key]++;
            }
        }

        return $counts;
    }

    private function bucketDefinitions(CarbonImmutable $start, CarbonImmutable $end, string $granularity): array
    {
        $cursor = $granularity === 'month' ? $start->startOfMonth() : $start->startOfDay();
        $lastInstant = $end->subSecond();
        $last = $granularity === 'month' ? $lastInstant->startOfMonth() : $lastInstant->startOfDay();
        $buckets = [];

        while ($cursor <= $last) {
            $key = $granularity === 'month' ? $cursor->format('Y-m') : $cursor->format('Y-m-d');
            $buckets[] = [
                'key' => $key,
                'label' => $granularity === 'month' ? $cursor->translatedFormat('M Y') : $cursor->format('d/m'),
            ];
            $cursor = $granularity === 'month' ? $cursor->addMonth() : $cursor->addDay();
        }

        return $buckets;
    }

    private function series(array $counts, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $granularity = $start->diffInDays($end) > 100 ? 'month' : 'day';
        $definitions = $this->bucketDefinitions($start, $end, $granularity);

        return array_map(
            fn (array $bucket) => [
                'date' => $bucket['key'],
                'label' => $bucket['label'],
                'count' => (int) ($counts[$bucket['key']] ?? 0),
            ],
            $definitions,
        );
    }

    private function combineSeries(array $base, array $series): array
    {
        $keys = array_keys($base);
        $result = [];
        foreach ($keys as $key) {
            $row = ['date' => $key];
            foreach ($series as $name => $values) {
                $row[$name] = (int) ($values[$key] ?? 0);
            }
            $result[] = $row;
        }

        return $result;
    }

    private function recentActivity(
        string $startUtc,
        string $endUtc,
        int $page,
        int $perPage,
        bool $canUsers,
        bool $canListings,
        bool $canVisits,
        bool $canReviews,
        bool $canSupport,
    ): array {
        $limit = min($page * $perPage, 500);
        $events = [];
        $total = 0;

        if ($canUsers) {
            $query = User::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc);
            $total += (clone $query)->count();
            foreach ((clone $query)->select(['id', 'created_at'])->latest()->orderBy('id')->limit($limit)->get() as $row) {
                $events[] = $this->event('user', 'Nouveau compte créé', $row->id, $row->id, $row->created_at, 'user');
            }
        }

        if ($canListings) {
            $query = Listing::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc);
            $total += (clone $query)->count();
            foreach ((clone $query)->select(['id', 'created_at'])->latest()->orderBy('id')->limit($limit)->get() as $row) {
                $events[] = $this->event('listing', 'Nouvelle annonce créée', $row->id, $row->id, $row->created_at, 'listing');
            }
        }

        if ($canListings) {
            $query = Listing::query()
                ->whereNotNull('published_at')
                ->where('published_at', '>=', $startUtc)->where('published_at', '<', $endUtc);
            $total += (clone $query)->count();
            foreach ((clone $query)->select(['id', 'published_at'])->latest('published_at')->orderBy('id')->limit($limit)->get() as $row) {
                $events[] = $this->event(
                    'listing_published',
                    'Nouvelle annonce publiée',
                    $row->id,
                    $row->id,
                    $row->published_at,
                    'listing',
                );
            }
        }

        if ($canVisits) {
            $query = VisitStatusHistory::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc);
            $total += (clone $query)->count();
            foreach ((clone $query)->select(['id', 'visit_id', 'created_at'])->latest()->orderBy('id')->limit($limit)->get() as $row) {
                $events[] = $this->event('visit', 'Mise à jour du statut d’une visite', $row->id, $row->visit_id, $row->created_at, 'visit');
            }
        }

        if ($canReviews) {
            $query = ListingReviewReport::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc);
            $total += (clone $query)->count();
            foreach ((clone $query)->select(['id', 'listing_review_id', 'created_at'])->latest()->orderBy('id')->limit($limit)->get() as $row) {
                $events[] = $this->event('review_report', 'Signalement d’avis reçu', $row->id, $row->id, $row->created_at, 'review_report');
            }
        }

        if ($canSupport) {
            $query = SupportTicket::query()->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc);
            $total += (clone $query)->count();
            foreach ((clone $query)->select(['id', 'created_at', 'priority'])->latest()->orderBy('id')->limit($limit)->get() as $row) {
                $label = $row->priority === 'urgent'
                    ? 'Nouveau ticket urgent'
                    : 'Nouveau ticket de support';
                $events[] = $this->event('support_ticket', $label, $row->id, $row->id, $row->created_at, 'support_ticket');
            }
        }

        usort($events, static function (array $left, array $right): int {
            $byDate = strcmp($right['occurred_at'], $left['occurred_at']);
            if ($byDate !== 0) {
                return $byDate;
            }

            $byType = strcmp($left['type'], $right['type']);
            if ($byType !== 0) {
                return $byType;
            }

            $leftEventId = (int) substr($left['id'], strrpos($left['id'], ':') + 1);
            $rightEventId = (int) substr($right['id'], strrpos($right['id'], ':') + 1);

            return $leftEventId <=> $rightEventId;
        });
        $offset = ($page - 1) * $perPage;
        $items = array_slice($events, $offset, $perPage);

        return [
            'data' => $items,
            'pagination' => [
                'total' => $total,
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'has_more' => $page < 20 && $total > ($offset + count($items)),
            ],
        ];
    }

    private function event(string $type, string $label, int $eventId, int $targetId, $occurredAt, string $targetType): array
    {
        return [
            'id' => $type.':'.$eventId,
            'type' => $type,
            'label' => $label,
            'occurred_at' => CarbonImmutable::parse($occurredAt)->utc()->toIso8601String(),
            'target' => ['type' => $targetType, 'id' => $targetId],
        ];
    }
}
