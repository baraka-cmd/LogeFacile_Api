<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingReport;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\Support\SupportTicket;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDispute;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class AdminDashboardService
{
    public function dashboard(array $filters, User $user): array
    {
        $timezone = config('app.timezone', 'UTC');
        $period = $this->period($filters, $timezone);
        $permissions = [
            'users' => $user->isAdmin() || $user->hasAnyPermission(['admin.users.view', 'admin.dashboard.view', 'admin.reports.view']),
            'listings' => $user->isAdmin() || $user->hasAnyPermission(['admin.listings.view', 'admin.dashboard.view', 'admin.reports.view']),
            'visits' => $user->isAdmin() || $user->hasAnyPermission(['admin.visits.view', 'admin.dashboard.view', 'admin.reports.view']),
            'reviews' => $user->isAdmin() || $user->hasAnyPermission(['admin.listing_reviews.view', 'admin.dashboard.view', 'admin.reports.view']),
            'support' => $user->isAdmin() || $user->hasAnyPermission(['admin.support.view', 'admin.dashboard.view', 'admin.reports.view']),
            'owner_verifications' => $user->isAdmin() || $user->hasAnyPermission(['admin.owners.verification.view', 'admin.dashboard.view', 'admin.reports.view']),
        ];

        $published = Listing::query()->published();
        $activeVerificationStatuses = ['submitted', 'under_review', 'correction_required', 'resubmitted'];
        $pendingReviews = ListingReviewReport::query()->whereIn('status', ['open', 'under_review', 'escalated']);
        $openTicketStatuses = ['open', 'pending', 'reopened'];

        $statistics = [];
        if ($permissions['users']) {
            $statistics += [
                'total_utilisateurs' => User::query()->count(),
                'total_proprietaires' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['owner', 'seller']))->count(),
                'total_locataires' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['tenant', 'client']))->count(),
            ];
        }
        if ($permissions['listings']) {
            $statistics += [
                'total_annonces' => Listing::query()->count(),
                'annonces_publiees' => (clone $published)->count(),
                'logements_disponibles' => (clone $published)->where('availability_status', 'available')->count(),
                'logements_loues' => Listing::query()->where('availability_status', 'rented')->count(),
                'annonces_retirees' => Listing::query()->where('moderation_status', 'removed')->count(),
                'annonces_brouillons' => Listing::query()->where('status', 'draft')->count(),
                'annonces_en_attente_moderation' => Listing::query()->whereIn('moderation_status', ['pending', 'under_review'])->count(),
                'annonces_signalees' => ListingReport::query()->whereIn('status', ['open', 'in_review'])->distinct('listing_id')->count('listing_id'),
            ];
        }

        $visits = $permissions['visits'] ? [
            'pending' => Visit::query()->where('status', 'pending')->count(),
            'awaiting_tenant_confirmation' => Visit::query()->where('status', 'awaiting_tenant_confirmation')->count(),
            'reschedule_pending' => Visit::query()->where('status', 'reschedule_pending')->count(),
            'confirmed' => Visit::query()->where('status', 'confirmed')->count(),
            'completed' => Visit::query()->where('status', 'completed')->count(),
            'rejected' => Visit::query()->where('status', 'rejected')->count(),
            'cancelled' => Visit::query()->where('status', 'cancelled')->count(),
            'no_show' => Visit::query()->where('status', 'no_show')->count(),
            'expired' => Visit::query()->where('status', 'expired')->count(),
            'disputed' => VisitDispute::query()->whereIn('status', ['open', 'under_review', 'awaiting_response', 'awaiting_evidence', 'escalated'])->distinct('visit_id')->count('visit_id'),
            'created' => $this->countInPeriod(Visit::query(), 'created_at', $period),
        ] : [];

        $reviews = $permissions['reviews'] ? [
            'publies' => ListingReview::query()->where('status', 'published')->count(),
            'signalements_ouverts' => (clone $pendingReviews)->count(),
        ] : [];
        $support = $permissions['support'] ? [
            'ouverts' => SupportTicket::query()->whereIn('status', $openTicketStatuses)->count(),
            'urgents' => SupportTicket::query()->whereIn('status', $openTicketStatuses)->where('priority', 'urgent')->count(),
        ] : [];

        $charts = [];
        $distributions = [];
        if ($permissions['users']) {
            $charts['inscriptions'] = $this->dailySeries(User::query(), 'created_at', $period, true);
        }
        if ($permissions['listings']) {
            $charts['publications_annonces'] = $this->dailySeries(Listing::query()->where('status', 'published'), 'published_at', $period);
            $distributions['quartiers'] = Listing::query()->published()->where('availability_status', 'available')->whereNotNull('neighborhood')->where('neighborhood', '<>', '')
                ->selectRaw('neighborhood as label, COUNT(*) as count')->groupBy('neighborhood')->orderByDesc('count')->limit(10)->get()->toArray();
            $distributions['types_logements'] = Listing::query()->published()->where('availability_status', 'available')->whereNotNull('property_type')
                ->selectRaw('property_type as label, COUNT(*) as count')->groupBy('property_type')->orderByDesc('count')->get()->toArray();
        }
        if ($permissions['visits']) {
            $charts['visites_creees'] = $this->dailySeries(Visit::query(), 'created_at', $period);
            $distributions['visites_par_statut'] = Visit::query()->selectRaw('status as label, COUNT(*) as count')->groupBy('status')->orderBy('status')->get()->toArray();
        }
        if ($permissions['reviews']) {
            $charts['avis_crees'] = $this->dailySeries(ListingReview::query(), 'created_at', $period);
            $charts['signalements_avis'] = $this->dailySeries(ListingReviewReport::query(), 'created_at', $period);
        }
        if ($permissions['support']) {
            $charts['tickets_support_crees'] = $this->dailySeries(SupportTicket::query(), 'created_at', $period);
        }

        $unavailable = [
            'admin_notifications_pending' => 'admin_notification_inbox_not_available',
            'available_homes_historical' => 'listing_availability_history_not_available',
            'review_publication_history' => 'review_published_at_not_available',
            'urgent_ticket_creation_history' => 'support_priority_history_not_available',
        ];
        $attention = [];
        if ($permissions['owner_verifications']) {
            $ownerAccounts = User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['owner', 'seller']));
            $attention['owners_pending_verification'] = (clone $ownerAccounts)->whereHas('latestOwnerVerificationCase', fn ($q) => $q->whereIn('status', $activeVerificationStatuses))->count();
            $attention['owners_verified'] = (clone $ownerAccounts)->whereHas('latestOwnerVerificationCase', fn ($q) => $q->where('status', 'approved')->where('identity_status', 'verified')->where('authority_status', 'verified'))->count();
        } else {
            $unavailable['owners_pending_verification'] = 'permission_denied';
        }
        if ($permissions['listings']) {
            $attention['listings_pending_moderation'] = $statistics['annonces_en_attente_moderation'];
            $attention['reported_listings'] = $statistics['annonces_signalees'];
        }
        if ($permissions['visits']) $attention += ['visits_pending' => $visits['pending'], 'visits_confirmed' => $visits['confirmed'], 'visits_completed' => $visits['completed'], 'visits_disputed' => $visits['disputed']];
        if ($permissions['reviews']) $attention += ['published_reviews' => $reviews['publies'], 'reported_reviews' => $reviews['signalements_ouverts']];
        if ($permissions['support']) $attention += ['open_support_tickets' => $support['ouverts'], 'urgent_support_tickets' => $support['urgents']];

        return [
            'period' => ['key' => $period['key'], 'timezone' => $timezone, 'from' => $period['from']->toISOString(), 'to' => $period['to']->toISOString()],
            'statistics' => $statistics,
            'attention' => $attention,
            'visits' => $visits,
            'reviews' => $reviews,
            'support' => $support,
            'permissions' => $permissions,
            'charts' => $charts,
            'distributions' => $distributions,
            'unavailable_metrics' => $unavailable,
            'recent_activity' => $this->recentActivity($period, (int) ($filters['activity_page'] ?? 1), (int) ($filters['activity_per_page'] ?? 10), $permissions),
        ];
    }

    private function period(array $filters, string $timezone): array
    {
        $now = CarbonImmutable::now($timezone);
        $key = $filters['period'] ?? '30d';
        [$from, $to] = match ($key) {
            'today' => [$now->startOfDay(), $now],
            '7d' => [$now->subDays(6)->startOfDay(), $now],
            '90d' => [$now->subDays(89)->startOfDay(), $now],
            '12m' => [$now->subMonths(11)->startOfMonth(), $now],
            'custom' => [CarbonImmutable::parse($filters['from'], $timezone)->startOfDay(), CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()],
            default => [$now->subDays(29)->startOfDay(), $now],
        };
        return ['key' => $key, 'from' => $from->utc(), 'to' => $to->utc(), 'local_from' => $from, 'local_to' => $to];
    }

    private function countInPeriod(Builder $query, string $column, array $period): int
    {
        return $query->where($column, '>=', $period['from'])->where($column, '<', $period['to'])->count();
    }

    private function dailySeries(Builder $query, string $column, array $period, bool $includeUserRoles = false): array
    {
        $select = "DATE($column) as date, COUNT(*) as count";
        if ($includeUserRoles) {
            $select .= ", SUM(CASE WHEN EXISTS (SELECT 1 FROM role_user ru INNER JOIN roles r ON r.id = ru.role_id WHERE ru.user_id = users.id AND r.name IN ('owner', 'seller')) THEN 1 ELSE 0 END) as proprietaires";
            $select .= ", SUM(CASE WHEN EXISTS (SELECT 1 FROM role_user ru INNER JOIN roles r ON r.id = ru.role_id WHERE ru.user_id = users.id AND r.name IN ('tenant', 'client')) THEN 1 ELSE 0 END) as locataires";
        }
        $rows = $query->whereNotNull($column)->where($column, '>=', $period['from'])->where($column, '<', $period['to'])
            ->selectRaw($select)->groupBy('date')->orderBy('date')->get()->keyBy('date');
        $series = [];
        for ($date = $period['local_from']->startOfDay(); $date < $period['local_to']; $date = $date->addDay()) {
            $key = $date->utc()->toDateString();
            $row = $rows[$key] ?? null;
            $point = ['date' => $date->toDateString(), 'count' => (int) ($row->count ?? 0)];
            if ($includeUserRoles) {
                $point['total'] = $point['count'];
                $point['proprietaires'] = (int) ($row->proprietaires ?? 0);
                $point['locataires'] = (int) ($row->locataires ?? 0);
            }
            $series[] = $point;
        }
        return $series;
    }

    private function recentActivity(array $period, int $page, int $perPage, array $permissions): array
    {
        $items = collect();
        $total = 0;
        $limit = min(max(1, $page) * max(1, min($perPage, 50)) + 1, 5000);
        $push = function (Builder $query, string $type, string $label, string $targetType, ?string $targetColumn = null, string $dateColumn = 'created_at') use ($items, &$total, $limit): void {
            $total += (clone $query)->count();
            $rows = $query->orderByDesc($dateColumn)->limit($limit)->get();
            foreach ($rows as $row) {
                $items->push(['id' => $type.'_'.$row->id, 'type' => $type, 'label' => $label, 'occurred_at' => $row->{$dateColumn}?->toISOString(), 'target' => ['type' => $targetType, 'id' => (int) ($targetColumn ? $row->{$targetColumn} : $row->id)]]);
            }
        };
        if ($permissions['users']) $push(User::query()->where('created_at', '>=', $period['from'])->where('created_at', '<', $period['to']), 'user.registered', 'Nouveau compte créé', 'user');
        if ($permissions['listings']) {
            $push(Listing::query()->whereNotNull('published_at')->where('published_at', '>=', $period['from'])->where('published_at', '<', $period['to']), 'listing.published', 'Annonce publiée', 'listing', null, 'published_at');
            $push(ListingReport::query()->where('created_at', '>=', $period['from'])->where('created_at', '<', $period['to']), 'listing.reported', 'Annonce signalée', 'listing', 'listing_id');
        }
        if ($permissions['visits']) $push(VisitDispute::query()->where('created_at', '>=', $period['from'])->where('created_at', '<', $period['to']), 'visit.disputed', 'Visite contestée', 'visit', 'visit_id');
        if ($permissions['reviews']) $push(ListingReviewReport::query()->where('created_at', '>=', $period['from'])->where('created_at', '<', $period['to']), 'review.reported', 'Avis signalé', 'review', 'listing_review_id');
        if ($permissions['owner_verifications']) $push(OwnerVerificationCase::query()->whereIn('status', ['approved', 'rejected'])->whereNotNull('decided_at')->where('decided_at', '>=', $period['from'])->where('decided_at', '<', $period['to']), 'owner_verification.decided', 'Dossier propriétaire traité', 'owner_verification', 'id', 'decided_at');

        $sorted = $items->sortByDesc('occurred_at')->values();
        $slice = $sorted->forPage(max(1, $page), max(1, min($perPage, 50)))->values();
        return ['data' => $slice, 'pagination' => ['current_page' => $page, 'per_page' => $perPage, 'total' => $total, 'has_more' => $page * $perPage < $total]];
    }
}
