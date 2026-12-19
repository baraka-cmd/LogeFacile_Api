<?php

namespace App\Services\Admin;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\Support\SupportTicket;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminReportService
{
    private const VISIT_STATUSES = [
        'pending', 'awaiting_tenant_confirmation', 'reschedule_pending',
        'confirmed', 'rejected', 'cancelled', 'completed', 'no_show', 'expired',
    ];

    public function generate(string $domain, array $filters, bool $includeRows = true, bool $includeComparison = true): array
    {
        [$start, $endExclusive] = $this->bounds($filters);
        $timezone = $filters['timezone'];
        $fromUtc = $start->setTimezone('UTC')->toDateTimeString();
        $toUtc = $endExclusive->setTimezone('UTC')->toDateTimeString();
        $groupBy = $filters['group_by'] ?? ($start->diffInDays($endExclusive) > 100 ? 'month' : 'day');

        $result = match ($domain) {
            'users' => $this->users($filters, $start, $endExclusive, $fromUtc, $toUtc, $timezone, $groupBy),
            'listings' => $this->listings($filters, $start, $endExclusive, $fromUtc, $toUtc, $timezone, $groupBy),
            'visits' => $this->visits($filters, $start, $endExclusive, $fromUtc, $toUtc, $timezone, $groupBy),
            'reviews' => $this->reviews($filters, $start, $endExclusive, $fromUtc, $toUtc, $timezone, $groupBy),
            'support' => $this->support($filters, $start, $endExclusive, $fromUtc, $toUtc, $timezone, $groupBy),
            default => abort(404),
        };

        $comparison = [];
        if ($includeComparison) {
            $durationSeconds = (int) $start->diffInSeconds($endExclusive);
            $previousStart = $start->subSeconds($durationSeconds);
            $previousEnd = $start;
            $previousFromUtc = $previousStart->setTimezone('UTC')->toDateTimeString();
            $previousToUtc = $previousEnd->setTimezone('UTC')->toDateTimeString();
            $previousSummary = $this->comparisonSummary($domain, $filters, $previousFromUtc, $previousToUtc);
            $comparisonKeys = [
                'users' => ['registrations'],
                'listings' => ['created', 'published_at_in_period'],
                'visits' => ['requests_received', 'eligible_for_decision', 'confirmed_requests', 'confirmations_in_period', 'completed_in_period', 'cancellations_in_period', 'expirations_in_period', 'rejections_in_period', 'no_show_declarations_in_period', 'owner_status_actions_in_period', 'requests_without_owner_action'],
                'reviews' => ['created', 'reports_received_in_period', 'reviews_with_owner_response', 'published_reviews_without_owner_response'],
                'support' => ['created', 'resolved_at_timestamp_in_period', 'human_first_reply_count'],
            ][$domain];
            $comparisonMetrics = [];
            foreach ($comparisonKeys as $key) {
                $currentValue = (int) ($result['summary'][$key] ?? 0);
                $previousValue = (int) ($previousSummary[$key] ?? 0);
                $comparisonMetrics[$key] = [
                    'current' => $currentValue,
                    'previous' => $previousValue,
                    'change_percent' => $previousValue === 0
                        ? null
                        : round((($currentValue - $previousValue) / $previousValue) * 100, 2),
                ];
            }
            $comparison = [
                'previous_period' => [
                    'from' => $previousStart->toIso8601String(),
                    'to_exclusive' => $previousEnd->toIso8601String(),
                ],
                'metrics' => $comparisonMetrics,
            ];
        }

        return [
            'domain' => $domain,
            'period' => [
                'from' => $start->toIso8601String(),
                'to_exclusive' => $endExclusive->toIso8601String(),
                'timezone' => $timezone,
                'group_by' => $groupBy,
            ],
            'generated_at' => now()->toIso8601String(),
            'summary' => $result['summary'],
            'comparison' => $comparison,
            'rows' => $includeRows ? $this->detailRows($domain, $filters, $fromUtc, $toUtc) : [],
            'series' => $result['series'] ?? [],
            'breakdown' => $result['breakdown'] ?? [],
            'unavailable_metrics' => $result['unavailable_metrics'] ?? [],
            'definitions' => $result['definitions'] ?? [],
        ];
    }

    private function users(array $f, CarbonImmutable $start, CarbonImmutable $end, string $from, string $to, string $tz, string $group): array
    {
        $owners = fn () => User::query()->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'owner')->where('roles.is_active', true));
        $tenants = fn () => User::query()->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'tenant')->where('roles.is_active', true));
        $registrations = User::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (($f['role'] ?? null) === 'owner') $registrations->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'owner')->where('roles.is_active', true));
        if (($f['role'] ?? null) === 'tenant') $registrations->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'tenant')->where('roles.is_active', true));
        if (($f['status'] ?? null) === 'active') $registrations->where('is_active', true)->where(fn (Builder $q) => $q->where('account_status', 'active')->orWhereNull('account_status'));
        if (($f['status'] ?? null) === 'suspended') $registrations->where(fn (Builder $q) => $q->where('account_status', 'suspended')->orWhereNotNull('suspended_at'));
        if (($f['status'] ?? null) === 'banned') $registrations->where(fn (Builder $q) => $q->where('account_status', 'banned')->orWhereNotNull('banned_at'));

        return [
            'summary' => [
                'total_accounts' => User::query()->count(),
                'registrations' => (clone $registrations)->count(),
                'owner_accounts' => $owners()->count(),
                'tenant_accounts' => $tenants()->count(),
                'authorized_accounts' => User::query()->where('is_active', true)
                    ->where(fn (Builder $q) => $q->where('account_status', 'active')->orWhereNull('account_status'))->count(),
                'currently_suspended_accounts' => User::query()->where(fn (Builder $q) => $q->where('account_status', 'suspended')->orWhereNotNull('suspended_at'))->count(),
                'currently_banned_accounts' => User::query()->where(fn (Builder $q) => $q->where('account_status', 'banned')->orWhereNotNull('banned_at'))->count(),
            ],
            'series' => $this->series($registrations, 'created_at', $start, $end, $tz, $group),
            'breakdown' => [
                'account_states' => User::query()->selectRaw("CASE WHEN banned_at IS NOT NULL OR account_status = 'banned' THEN 'Bannis' WHEN suspended_at IS NOT NULL OR account_status = 'suspended' THEN 'Suspendus' WHEN is_active = 1 AND (account_status = 'active' OR account_status IS NULL) THEN 'Autorisés' ELSE 'Autres' END as label, COUNT(*) as value")
                    ->groupByRaw("CASE WHEN banned_at IS NOT NULL OR account_status = 'banned' THEN 'Bannis' WHEN suspended_at IS NOT NULL OR account_status = 'suspended' THEN 'Suspendus' WHEN is_active = 1 AND (account_status = 'active' OR account_status IS NULL) THEN 'Autorisés' ELSE 'Autres' END")
                    ->get()->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all(),
                'roles' => [
                    ['label' => 'Propriétaires', 'value' => $owners()->count()],
                    ['label' => 'Locataires', 'value' => $tenants()->count()],
                ],
            ],
            'unavailable_metrics' => [
                'suspensions_in_period' => 'L’historique des événements de suspension n’est pas disponible ; seul le nombre actuellement suspendu est mesuré.',
                'reactivations_in_period' => 'Aucun historique fiable des réactivations n’est disponible.',
                'active_users_by_activity' => 'Aucun journal d’activité utilisateur complet n’est disponible pour définir une activité réelle.',
            ],
            'definitions' => [
                'registrations' => 'Comptes créés pendant la période ; un compte est compté une seule fois.',
                'authorized_accounts' => 'Comptes actuellement actifs avec account_status actif ou nul.',
                'roles' => 'Populations par rôle ; un compte portant les deux rôles peut apparaître dans les deux groupes.',
            ],
        ];
    }

    private function listings(array $f, CarbonImmutable $start, CarbonImmutable $end, string $from, string $to, string $tz, string $group): array
    {
        $baseListings = Listing::query();
        if (!empty($f['neighborhood'])) $baseListings->where('neighborhood', $f['neighborhood']);
        if (!empty($f['property_type'])) $baseListings->where('property_type', $f['property_type']);
        if (!empty($f['availability_status'])) $baseListings->where('availability_status', $f['availability_status']);
        if (!empty($f['moderation_status'])) $baseListings->where('moderation_status', $f['moderation_status']);
        $created = (clone $baseListings)->where('created_at', '>=', $from)->where('created_at', '<', $to);
        $publishedEvents = (clone $baseListings)->whereNotNull('published_at')->where('published_at', '>=', $from)->where('published_at', '<', $to);
        $current = (clone $baseListings)->published();

        $neighborhoods = (clone $current)->selectRaw("COALESCE(NULLIF(TRIM(neighborhood), ''), 'Non renseigné') as label, COUNT(*) as value")
            ->groupByRaw("COALESCE(NULLIF(TRIM(neighborhood), ''), 'Non renseigné')")->orderByDesc('value')->limit(20)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all();
        $types = (clone $current)->selectRaw('property_type as label, COUNT(*) as value')
            ->groupBy('property_type')->orderByDesc('value')->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all();

        return [
            'summary' => [
                'created' => (clone $created)->count(),
                'published_at_in_period' => (clone $publishedEvents)->count(),
                'currently_published' => (clone $current)->count(),
                'currently_available' => (clone $current)->where('availability_status', 'available')->count(),
                'currently_rented' => (clone $current)->where('availability_status', 'rented')->count(),
                'currently_draft' => (clone $baseListings)->where('status', 'draft')->count(),
                'currently_pending_moderation' => (clone $baseListings)->where('moderation_status', 'pending')->count(),
                'currently_flagged' => (clone $baseListings)->where('moderation_status', 'flagged')->count(),
                'currently_removed_by_moderation' => (clone $baseListings)->where('moderation_status', 'removed')->count(),
            ],
            'series' => $this->series($created, 'created_at', $start, $end, $tz, $group),
            'breakdown' => [
                'neighborhoods' => $neighborhoods,
                'property_types' => $types,
                'listing_statuses' => (clone $baseListings)->selectRaw('status as label, COUNT(*) as value')
                    ->groupBy('status')->orderByDesc('value')->get()
                    ->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all(),
                'moderation_statuses' => (clone $baseListings)->selectRaw('moderation_status as label, COUNT(*) as value')
                    ->groupBy('moderation_status')->orderByDesc('value')->get()
                    ->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all(),
            ],
            'unavailable_metrics' => [
                'withdrawals_in_period' => 'Les transitions historiques de retrait volontaire et d’archivage ne sont pas conservées de façon démontrée.',
                'moderation_removals_in_period' => 'Le statut courant et moderated_at ne permettent pas de reconstituer toutes les transitions historiques.',
                'publication_transitions_in_period' => 'Le champ published_at ne constitue pas un journal complet des publications et republications.',
                'historical_availability' => 'Aucun historique complet de disponibilité des annonces n’est disponible.',
                'moderation_suspension_events' => 'Le modèle ne possède pas de statut distinct de suspension de modération ; le rapport distingue les états pending, flagged et removed existants.',
            ],
            'definitions' => [
                'published_at_in_period' => 'Annonces dont le champ published_at se situe dans la période ; ce champ ne prouve pas chaque republication historique.',
                'currently_published' => 'Instantané des annonces publiées et de modération normale à la génération du rapport.',
                'currently_available' => 'Annonces publiées et déclarées disponibles au moment du rapport.',
                'neighborhoods' => 'Répartition des annonces publiées actuellement, regroupées par quartier ; les quartiers vides sont regroupés sous Non renseigné.',
                'property_types' => 'Répartition des annonces publiées actuellement selon le type de logement enregistré.',
            ],
        ];
    }

    private function visits(array $f, CarbonImmutable $start, CarbonImmutable $end, string $from, string $to, string $tz, string $group): array
    {
        $created = Visit::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (!empty($f['status'])) $created->where('status', $f['status']);
        if (!empty($f['listing_id'])) $created->where('listing_id', (int) $f['listing_id']);
        $transitions = VisitStatusHistory::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (!empty($f['status'])) $transitions->where('new_status', $f['status']);
        if (!empty($f['listing_id'])) $transitions->whereHas('visit', fn (Builder $q) => $q->where('listing_id', (int) $f['listing_id']));
        $events = $transitions->selectRaw('new_status, COUNT(*) as total')->groupBy('new_status')->pluck('total', 'new_status');
        $currentQuery = Visit::query();
        if (!empty($f['listing_id'])) $currentQuery->where('listing_id', (int) $f['listing_id']);
        if (!empty($f['status'])) $currentQuery->where('status', $f['status']);
        $current = $currentQuery->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $eventBreakdown = [];
        foreach (self::VISIT_STATUSES as $status) $eventBreakdown[] = ['label' => $status, 'value' => (int) ($events[$status] ?? 0)];
        $currentBreakdown = [];
        foreach (self::VISIT_STATUSES as $status) $currentBreakdown[] = ['label' => $status, 'value' => (int) ($current[$status] ?? 0)];

        $firstOwnerResponses = DB::table('visit_status_histories as histories')
            ->join('visits as visits', 'visits.id', '=', 'histories.visit_id')
            ->where('visits.created_at', '>=', $from)->where('visits.created_at', '<', $to)
            ->whereColumn('histories.changed_by', 'visits.owner_id')
            ->whereColumn('histories.created_at', '>=', 'visits.created_at')
            ->where('histories.created_at', '<', $to)
            ->when(!empty($f['listing_id']), fn ($q) => $q->where('visits.listing_id', (int) $f['listing_id']))
            ->when(!empty($f['status']), fn ($q) => $q->where('visits.status', $f['status']))
            ->selectRaw('visits.id, visits.created_at as request_created_at, MIN(histories.created_at) as first_response_at')
            ->groupBy('visits.id', 'visits.created_at')
            ->cursor();
        $ownerResponseCount = 0;
        $ownerResponseMinutes = 0;
        foreach ($firstOwnerResponses as $response) {
            $ownerResponseCount++;
            $ownerResponseMinutes += max(0, CarbonImmutable::parse($response->request_created_at)
                ->diffInMinutes(CarbonImmutable::parse($response->first_response_at), false));
        }
        $withoutOwnerResponse = (clone $created)->whereDoesntHave('histories', fn (Builder $q) => $q
            ->whereColumn('visit_status_histories.changed_by', 'visits.owner_id')
            ->whereColumn('visit_status_histories.created_at', '>=', 'visits.created_at')
            ->where('visit_status_histories.created_at', '<', $to));
        $eligibleRequests = (clone $created)->whereNotIn('status', ['pending', 'awaiting_tenant_confirmation', 'reschedule_pending'])->count();
        $confirmedRequests = (clone $created)->whereHas('histories', fn (Builder $q) => $q->where('new_status', 'confirmed'))->count();

        return [
            'summary' => [
                'requests_received' => (clone $created)->count(),
                'eligible_for_decision' => $eligibleRequests,
                'confirmed_requests' => $confirmedRequests,
                'confirmation_rate' => $eligibleRequests === 0 ? null : round(($confirmedRequests / $eligibleRequests) * 100, 2),
                'confirmations_in_period' => (int) ($events['confirmed'] ?? 0),
                'completed_in_period' => (int) ($events['completed'] ?? 0),
                'cancellations_in_period' => (int) ($events['cancelled'] ?? 0),
                'expirations_in_period' => (int) ($events['expired'] ?? 0),
                'rejections_in_period' => (int) ($events['rejected'] ?? 0),
                'no_show_declarations_in_period' => (int) ($events['no_show'] ?? 0),
                'owner_status_actions_in_period' => $ownerResponseCount,
                'average_first_owner_action_minutes' => $ownerResponseCount === 0 ? null : round($ownerResponseMinutes / $ownerResponseCount, 2),
                'requests_without_owner_action' => (clone $withoutOwnerResponse)->count(),
            ],
            'series' => $this->series($created, 'created_at', $start, $end, $tz, $group),
            'breakdown' => ['status_transitions' => $eventBreakdown, 'current_status' => $currentBreakdown],
            'unavailable_metrics' => [
                'visit_disputes' => 'Aucun workflow de contestation de visite n’est présent dans les sources métier auditées.',
                'confirmed_no_shows' => 'Le statut no_show représente une déclaration ; aucun état distinct de confirmation de non-présentation n’est disponible.',
                'response_time_coverage' => 'Le délai est calculé uniquement lorsqu’une transition de statut attribuée au propriétaire est historisée ; les anciens dossiers sans transition attribuable ne permettent pas de reconstruire une réponse.',
            ],
            'definitions' => [
                'requests_received' => 'Demandes créées pendant la période.',
                'status_transitions' => 'Nombre de transitions enregistrées dans visit_status_histories, par nouveau statut.',
                'current_status' => 'Instantané des statuts actuels, indépendant de la période sélectionnée.',
                'first_owner_action' => 'Première transition historisée attribuée au propriétaire, postérieure à la demande et survenue avant la fin exclusive de la période.',
                'owner_status_actions_in_period' => 'Nombre de demandes de la période ayant reçu au moins une première action historisée du propriétaire avant la fin de la période ; une demande compte une seule fois.',
                'average_first_owner_action_minutes' => 'Moyenne du délai calendaire entre création de la demande et première transition attribuée au propriétaire, uniquement pour les demandes ayant reçu cette action dans la période.',
                'requests_without_owner_action' => 'Demandes créées dans la période sans transition attribuée au propriétaire avant la fin de cette période.',
            ],
        ];
    }

    private function reviews(array $f, CarbonImmutable $start, CarbonImmutable $end, string $from, string $to, string $tz, string $group): array
    {
        $created = ListingReview::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (!empty($f['rating'])) $created->where('rating', (int) $f['rating']);
        if (!empty($f['status'])) $created->where('status', $f['status']);
        if (!empty($f['listing_id'])) $created->where('listing_id', (int) $f['listing_id']);
        $currentReviews = ListingReview::query()
            ->when(!empty($f['listing_id']), fn ($q) => $q->where('listing_id', (int) $f['listing_id']))
            ->when(!empty($f['rating']), fn ($q) => $q->where('rating', (int) $f['rating']))
            ->when(!empty($f['status']), fn ($q) => $q->where('status', $f['status']));
        $published = (clone $currentReviews)->where('status', 'published');
        $reports = ListingReviewReport::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (!empty($f['listing_id']) || !empty($f['rating']) || !empty($f['status'])) {
            $reports->whereHas('review', function (Builder $q) use ($f): void {
                if (!empty($f['listing_id'])) $q->where('listing_id', (int) $f['listing_id']);
                if (!empty($f['rating'])) $q->where('rating', (int) $f['rating']);
                if (!empty($f['status'])) $q->where('status', $f['status']);
            });
        }
        $reportStatuses = (clone $reports)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $ratingRows = (clone $published)->selectRaw('rating, COUNT(*) as total')->groupBy('rating')->orderBy('rating')->get()
            ->map(fn ($r) => ['label' => (string) $r->rating, 'value' => (int) $r->total])->all();

        $responseDelays = DB::table('listing_review_responses as responses')
            ->join('listing_reviews as reviews', 'reviews.id', '=', 'responses.listing_review_id')
            ->where('reviews.created_at', '>=', $from)->where('reviews.created_at', '<', $to)
            ->when(!empty($f['listing_id']), fn ($q) => $q->where('reviews.listing_id', (int) $f['listing_id']))
            ->when(!empty($f['rating']), fn ($q) => $q->where('reviews.rating', (int) $f['rating']))
            ->when(!empty($f['status']), fn ($q) => $q->where('reviews.status', $f['status']))
            ->select(['reviews.created_at as review_created_at', 'responses.created_at as response_created_at'])
            ->cursor();
        $responseCount = 0;
        $responseDelayTotal = 0;
        foreach ($responseDelays as $responseDelay) {
            $responseCount++;
            $responseDelayTotal += max(0, CarbonImmutable::parse($responseDelay->review_created_at)
                ->diffInMinutes(CarbonImmutable::parse($responseDelay->response_created_at), false));
        }

        return [
            'summary' => [
                'created' => (clone $created)->count(),
                'currently_published' => (clone $published)->count(),
                'currently_hidden' => (clone $currentReviews)->where('status', 'hidden')->count(),
                'currently_pending' => (clone $currentReviews)->where('status', 'pending')->count(),
                'currently_rejected' => (clone $currentReviews)->where('status', 'rejected')->count(),
                'currently_removed' => (clone $currentReviews)->where('status', 'removed')->count(),
                'published_average_rating' => round((float) ((clone $published)->avg('rating') ?? 0), 2),
                'period_average_rating' => round((float) ((clone $published)->where('created_at', '>=', $from)->where('created_at', '<', $to)->avg('rating') ?? 0), 2),
                'reviews_with_reports_in_period' => (clone $reports)->distinct('listing_review_id')->count('listing_review_id'),
                'reports_received_in_period' => (clone $reports)->count(),
                'reports_open_now' => ListingReviewReport::query()->where('status', 'open')->when(!empty($f['listing_id']) || !empty($f['rating']) || !empty($f['status']), function ($q) use ($f): void { $q->whereHas('review', function (Builder $review) use ($f): void { if (!empty($f['listing_id'])) $review->where('listing_id', (int) $f['listing_id']); if (!empty($f['rating'])) $review->where('rating', (int) $f['rating']); if (!empty($f['status'])) $review->where('status', $f['status']); }); })->count(),
                'reviews_with_owner_response' => $responseCount,
                'published_reviews_without_owner_response' => (clone $published)->where('created_at', '>=', $from)->where('created_at', '<', $to)->whereDoesntHave('response')->count(),
                'average_owner_response_minutes' => $responseCount === 0 ? null : round($responseDelayTotal / $responseCount, 2),
            ],
            'series' => $this->series($created, 'created_at', $start, $end, $tz, $group),
            'breakdown' => [
                'ratings' => $ratingRows,
                'current_statuses' => (clone $currentReviews)
                    ->selectRaw('status as label, COUNT(*) as value')->groupBy('status')->orderByDesc('value')->get()
                    ->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all(),
                'report_statuses' => collect($reportStatuses)->map(fn ($v, $k) => ['label' => (string) $k, 'value' => (int) $v])->values()->all(),
            ],
            'unavailable_metrics' => [
                'review_publication_events' => 'La date de publication historique des avis n’est pas conservée séparément de created_at.',
            ],
            'definitions' => [
                'published_average_rating' => 'Moyenne des avis actuellement publiés ; les avis masqués sont exclus.',
                'reports_received_in_period' => 'Nombre de signalements distincts créés pendant la période ; un avis peut en recevoir plusieurs.',
                'response_delay' => 'Délai entre création de l’avis et création de la réponse propriétaire existante.',
            ],
        ];
    }

    private function support(array $f, CarbonImmutable $start, CarbonImmutable $end, string $from, string $to, string $tz, string $group): array
    {
        $created = SupportTicket::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (!empty($f['status'])) $created->where('status', $f['status']);
        if (!empty($f['category'])) $created->where('category', $f['category']);
        if (!empty($f['priority'])) $created->where('priority', $f['priority']);
        $currentTickets = SupportTicket::query()
            ->when(!empty($f['category']), fn ($q) => $q->where('category', $f['category']))
            ->when(!empty($f['priority']), fn ($q) => $q->where('priority', $f['priority']))
            ->when(!empty($f['status']), fn ($q) => $q->where('status', $f['status']));
        $active = (clone $currentTickets)->whereIn('status', ['open', 'pending', 'reopened']);
        $resolvedInPeriod = SupportTicket::query()->whereNotNull('resolved_at')
            ->where('resolved_at', '>=', $from)->where('resolved_at', '<', $to);
        if (!empty($f['status'])) $resolvedInPeriod->where('status', $f['status']);
        if (!empty($f['category'])) $resolvedInPeriod->where('category', $f['category']);
        if (!empty($f['priority'])) $resolvedInPeriod->where('priority', $f['priority']);
        $firstReplies = DB::table('ticket_messages')
            ->join('support_tickets as reply_tickets', 'reply_tickets.id', '=', 'ticket_messages.ticket_id')
            ->selectRaw('ticket_messages.ticket_id, MIN(ticket_messages.created_at) as first_response_at')
            ->where('ticket_messages.sender_type', 'admin')
            ->whereNull('ticket_messages.deleted_at')
            ->whereColumn('ticket_messages.created_at', '>=', 'reply_tickets.created_at')
            ->groupBy('ticket_messages.ticket_id');
        $replyQuery = DB::table('support_tickets as tickets')
            ->joinSub($firstReplies, 'first_replies', fn ($join) => $join->on('first_replies.ticket_id', '=', 'tickets.id'))
            ->where('tickets.created_at', '>=', $from)->where('tickets.created_at', '<', $to)
            ->when(!empty($f['category']), fn ($q) => $q->where('tickets.category', $f['category']))
            ->when(!empty($f['priority']), fn ($q) => $q->where('tickets.priority', $f['priority']))
            ->when(!empty($f['status']), fn ($q) => $q->where('tickets.status', $f['status']))
            ->select(['tickets.created_at', 'first_replies.first_response_at']);
        $replyCount = 0;
        $replyDelayTotal = 0;
        foreach ($replyQuery->cursor() as $replyRow) {
            $replyCount++;
            $replyDelayTotal += max(0, CarbonImmutable::parse($replyRow->created_at)
                ->diffInMinutes(CarbonImmutable::parse($replyRow->first_response_at), false));
        }
        $categories = (clone $created)->selectRaw('category as label, COUNT(*) as value')->groupBy('category')->orderByDesc('value')->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all();

        return [
            'summary' => [
                'created' => (clone $created)->count(),
                'currently_open' => (clone $currentTickets)->where('status', 'open')->count(),
                'currently_pending' => (clone $currentTickets)->where('status', 'pending')->count(),
                'currently_reopened' => (clone $currentTickets)->where('status', 'reopened')->count(),
                'currently_urgent' => (clone $currentTickets)->where('priority', 'urgent')->count(),
                'active_workload' => (clone $active)->count(),
                'resolved_at_timestamp_in_period' => (clone $resolvedInPeriod)->count(),
                'currently_resolved' => (clone $currentTickets)->where('status', 'resolved')->count(),
                'currently_closed' => (clone $currentTickets)->where('status', 'closed')->count(),
                'tickets_without_human_reply_in_period' => (clone $created)->whereDoesntHave('messages', fn (Builder $q) => $q
                    ->where('sender_type', 'admin')
                    ->whereNull('ticket_messages.deleted_at')
                    ->whereColumn('ticket_messages.created_at', '>=', 'support_tickets.created_at'))->count(),
                'human_first_reply_count' => $replyCount,
                'average_first_reply_minutes' => $replyCount === 0 ? null : round($replyDelayTotal / $replyCount, 2),
            ],
            'series' => $this->series($created, 'created_at', $start, $end, $tz, $group),
            'breakdown' => [
                'categories' => $categories,
                'current_statuses' => (clone $currentTickets)
                    ->selectRaw('status as label, COUNT(*) as value')
                    ->groupBy('status')->orderByDesc('value')->get()
                    ->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all(),
            ],
            'unavailable_metrics' => [
                'final_resolution_duration' => 'L’historique des résolutions et réouvertures n’est pas conservé intégralement ; resolved_at décrit uniquement l’état actuellement enregistré.',
                'resolution_events_in_period' => 'Le système efface resolved_at lors d’une réouverture ; le nombre historique complet de résolutions ne peut donc pas être reconstitué.',
                'business_hours_sla' => 'Aucun calendrier d’heures ouvrables n’est défini ; les délais sont exprimés en minutes calendaires.',
            ],
            'definitions' => [
                'currently_open' => 'Nombre de tickets dont le statut courant est strictement open.',
                'active_workload' => 'Tickets open, pending ou reopened ; les files en attente sont présentées séparément.',
                'resolved_at_timestamp_in_period' => 'Tickets dont le resolved_at actuellement conservé se situe dans la période ; ce n’est pas un décompte exhaustif des événements de résolution.',
                'first_reply' => 'Premier message sender_type=admin ; les messages système sont exclus.',
            ],
        ];
    }



    private function comparisonSummary(string $domain, array $f, string $from, string $to): array
    {
        if ($domain === 'users') {
            $query = User::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
            if (($f['role'] ?? null) === 'owner') $query->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'owner')->where('roles.is_active', true));
            if (($f['role'] ?? null) === 'tenant') $query->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'tenant')->where('roles.is_active', true));
            if (($f['status'] ?? null) === 'active') $query->where('is_active', true)->where(fn (Builder $q) => $q->where('account_status', 'active')->orWhereNull('account_status'));
            if (($f['status'] ?? null) === 'suspended') $query->where(fn (Builder $q) => $q->where('account_status', 'suspended')->orWhereNotNull('suspended_at'));
            if (($f['status'] ?? null) === 'banned') $query->where(fn (Builder $q) => $q->where('account_status', 'banned')->orWhereNotNull('banned_at'));
            return ['registrations' => $query->count()];
        }

        if ($domain === 'listings') {
            $query = Listing::query();
            foreach (['neighborhood', 'property_type', 'availability_status', 'moderation_status'] as $filter) {
                if (!empty($f[$filter])) $query->where($filter, $f[$filter]);
            }
            return [
                'created' => (clone $query)->where('created_at', '>=', $from)->where('created_at', '<', $to)->count(),
                'published_at_in_period' => (clone $query)->whereNotNull('published_at')->where('published_at', '>=', $from)->where('published_at', '<', $to)->count(),
            ];
        }

        if ($domain === 'visits') {
            $created = Visit::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
            $history = VisitStatusHistory::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
            if (!empty($f['status'])) {
                $created->where('status', $f['status']);
                $history->where('new_status', $f['status']);
            }
            if (!empty($f['listing_id'])) {
                $created->where('listing_id', (int) $f['listing_id']);
                $history->whereHas('visit', fn (Builder $q) => $q->where('listing_id', (int) $f['listing_id']));
            }
            $events = $history->selectRaw('new_status, COUNT(*) as total')->groupBy('new_status')->pluck('total', 'new_status');
            $firstOwnerResponseCount = DB::table('visit_status_histories as histories')
                ->join('visits as visits', 'visits.id', '=', 'histories.visit_id')
                ->where('visits.created_at', '>=', $from)->where('visits.created_at', '<', $to)
                ->whereColumn('histories.changed_by', 'visits.owner_id')
                ->whereColumn('histories.created_at', '>=', 'visits.created_at')
                ->where('histories.created_at', '<', $to)
                ->when(!empty($f['listing_id']), fn ($q) => $q->where('visits.listing_id', (int) $f['listing_id']))
                ->when(!empty($f['status']), fn ($q) => $q->where('visits.status', $f['status']))
                ->distinct()->count('visits.id');
            $withoutOwnerResponse = (clone $created)->whereDoesntHave('histories', fn (Builder $q) => $q
                ->whereColumn('visit_status_histories.changed_by', 'visits.owner_id')
                ->whereColumn('visit_status_histories.created_at', '>=', 'visits.created_at')
                ->where('visit_status_histories.created_at', '<', $to));
            $eligibleRequests = (clone $created)->whereNotIn('status', ['pending', 'awaiting_tenant_confirmation', 'reschedule_pending'])->count();
            $confirmedRequests = (clone $created)->whereHas('histories', fn (Builder $q) => $q->where('new_status', 'confirmed'))->count();
            return [
                'requests_received' => $created->count(),
                'eligible_for_decision' => $eligibleRequests,
                'confirmed_requests' => $confirmedRequests,
                'confirmations_in_period' => (int) ($events['confirmed'] ?? 0),
                'completed_in_period' => (int) ($events['completed'] ?? 0),
                'cancellations_in_period' => (int) ($events['cancelled'] ?? 0),
                'expirations_in_period' => (int) ($events['expired'] ?? 0),
                'rejections_in_period' => (int) ($events['rejected'] ?? 0),
                'no_show_declarations_in_period' => (int) ($events['no_show'] ?? 0),
                'owner_status_actions_in_period' => $firstOwnerResponseCount,
                'requests_without_owner_action' => $withoutOwnerResponse->count(),
            ];
        }

        if ($domain === 'reviews') {
            $created = ListingReview::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
            $reports = ListingReviewReport::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
            $responses = DB::table('listing_review_responses as responses')
                ->join('listing_reviews as reviews', 'reviews.id', '=', 'responses.listing_review_id')
                ->where('reviews.created_at', '>=', $from)->where('reviews.created_at', '<', $to);
            if (!empty($f['rating'])) $created->where('rating', (int) $f['rating']);
            if (!empty($f['status'])) $created->where('status', $f['status']);
            if (!empty($f['listing_id'])) {
                $created->where('listing_id', (int) $f['listing_id']);
                $responses->where('reviews.listing_id', (int) $f['listing_id']);
            }
            if (!empty($f['rating'])) $responses->where('reviews.rating', (int) $f['rating']);
            if (!empty($f['status'])) $responses->where('reviews.status', $f['status']);
            if (!empty($f['listing_id']) || !empty($f['rating']) || !empty($f['status'])) {
                $reports->whereHas('review', function (Builder $q) use ($f): void {
                    if (!empty($f['listing_id'])) $q->where('listing_id', (int) $f['listing_id']);
                    if (!empty($f['rating'])) $q->where('rating', (int) $f['rating']);
                    if (!empty($f['status'])) $q->where('status', $f['status']);
                });
            }
            return [
                'created' => $created->count(),
                'reports_received_in_period' => $reports->count(),
                'reviews_with_owner_response' => $responses->count(),
                'published_reviews_without_owner_response' => (clone $created)->where('status', 'published')->whereDoesntHave('response')->count(),
            ];
        }

        if ($domain === 'support') {
            $created = SupportTicket::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
            $resolved = SupportTicket::query()->whereNotNull('resolved_at')->where('resolved_at', '>=', $from)->where('resolved_at', '<', $to);
            foreach (['category', 'priority', 'status'] as $filter) {
                if (!empty($f[$filter])) {
                    $created->where($filter, $f[$filter]);
                    $resolved->where($filter, $f[$filter]);
                }
            }
            $firstReplies = DB::table('ticket_messages')
                ->join('support_tickets as reply_tickets', 'reply_tickets.id', '=', 'ticket_messages.ticket_id')
                ->selectRaw('ticket_messages.ticket_id, MIN(ticket_messages.created_at) as first_response_at')
                ->where('ticket_messages.sender_type', 'admin')
                ->whereNull('ticket_messages.deleted_at')
                ->whereColumn('ticket_messages.created_at', '>=', 'reply_tickets.created_at')
                ->groupBy('ticket_messages.ticket_id');
            $replyQuery = DB::table('support_tickets as tickets')
                ->joinSub($firstReplies, 'first_replies', fn ($join) => $join->on('first_replies.ticket_id', '=', 'tickets.id'))
                ->where('tickets.created_at', '>=', $from)->where('tickets.created_at', '<', $to);
            foreach (['category', 'priority', 'status'] as $filter) {
                if (!empty($f[$filter])) $replyQuery->where('tickets.' . $filter, $f[$filter]);
            }
            return [
                'created' => $created->count(),
                'resolved_at_timestamp_in_period' => $resolved->count(),
                'human_first_reply_count' => $replyQuery->count(),
            ];
        }

        abort(404);
    }

    private function detailRows(string $domain, array $filters, string $from, string $to): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 25);

        $paginator = match ($domain) {
            'users' => $this->userRows($filters, $from, $to, $page, $perPage),
            'listings' => $this->listingRows($filters, $from, $to, $page, $perPage),
            'visits' => $this->visitRows($filters, $from, $to, $page, $perPage),
            'reviews' => $this->reviewRows($filters, $from, $to, $page, $perPage),
            'support' => $this->supportRows($filters, $from, $to, $page, $perPage),
            default => abort(404),
        };

        return $paginator->toArray();
    }

    private function userRows(array $f, string $from, string $to, int $page, int $perPage)
    {
        $query = User::query()->with(['roles' => fn ($q) => $q->where('roles.is_active', true)->select(['roles.id', 'roles.name'])])
            ->select(['id', 'account_status', 'is_active', 'suspended_at', 'banned_at', 'created_at'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (($f['role'] ?? null) === 'owner') $query->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'owner')->where('roles.is_active', true));
        if (($f['role'] ?? null) === 'tenant') $query->whereHas('roles', fn (Builder $q) => $q->where('roles.name', 'tenant')->where('roles.is_active', true));
        if (($f['status'] ?? null) === 'active') $query->where('is_active', true)->where(fn (Builder $q) => $q->where('account_status', 'active')->orWhereNull('account_status'));
        if (($f['status'] ?? null) === 'suspended') $query->where(fn (Builder $q) => $q->where('account_status', 'suspended')->orWhereNotNull('suspended_at'));
        if (($f['status'] ?? null) === 'banned') $query->where(fn (Builder $q) => $q->where('account_status', 'banned')->orWhereNotNull('banned_at'));

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (User $user) => [
                'id' => $user->id,
                'roles' => $user->roles->pluck('name')->values()->all(),
                'account_status' => $user->account_status,
                'is_active' => (bool) $user->is_active,
                'is_suspended' => $user->account_status === 'suspended' || $user->suspended_at !== null,
                'is_banned' => $user->account_status === 'banned' || $user->banned_at !== null,
                'created_at' => $user->created_at?->toIso8601String(),
            ]);
    }

    private function listingRows(array $f, string $from, string $to, int $page, int $perPage)
    {
        $query = Listing::query()->select([
            'id', 'title', 'property_type', 'neighborhood', 'status',
            'moderation_status', 'availability_status', 'created_at',
        ])->where('created_at', '>=', $from)->where('created_at', '<', $to);
        foreach (['neighborhood', 'property_type', 'availability_status', 'moderation_status'] as $filter) {
            if (!empty($f[$filter])) $query->where($filter, $f[$filter]);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (Listing $listing) => [
                'id' => $listing->id,
                'title' => $listing->title,
                'property_type' => $listing->property_type,
                'neighborhood' => $listing->neighborhood,
                'status' => $listing->status,
                'moderation_status' => $listing->moderation_status,
                'availability_status' => $listing->availability_status,
                'created_at' => $listing->created_at?->toIso8601String(),
            ]);
    }

    private function visitRows(array $f, string $from, string $to, int $page, int $perPage)
    {
        $query = Visit::query()->with('listing:id,title,neighborhood')
            ->select(['id', 'reference', 'listing_id', 'status', 'requested_for', 'created_at'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (!empty($f['status'])) $query->where('status', $f['status']);
        if (!empty($f['listing_id'])) $query->where('listing_id', (int) $f['listing_id']);

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (Visit $visit) => [
                'reference' => $visit->reference,
                'listing_title' => $visit->listing?->title,
                'neighborhood' => $visit->listing?->neighborhood,
                'status' => $visit->status,
                'requested_for' => $visit->requested_for?->toIso8601String(),
                'created_at' => $visit->created_at?->toIso8601String(),
            ]);
    }

    private function reviewRows(array $f, string $from, string $to, int $page, int $perPage)
    {
        $query = ListingReview::query()->with('listing:id,title')
            ->select(['id', 'listing_id', 'rating', 'status', 'created_at'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $to);
        if (!empty($f['rating'])) $query->where('rating', (int) $f['rating']);
        if (!empty($f['status'])) $query->where('status', $f['status']);
        if (!empty($f['listing_id'])) $query->where('listing_id', (int) $f['listing_id']);

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (ListingReview $review) => [
                'listing_title' => $review->listing?->title,
                'rating' => $review->rating,
                'status' => $review->status,
                'created_at' => $review->created_at?->toIso8601String(),
            ]);
    }

    private function supportRows(array $f, string $from, string $to, int $page, int $perPage)
    {
        $query = SupportTicket::query()->select([
            'id', 'ticket_number', 'category', 'priority', 'status', 'created_at',
        ])->where('created_at', '>=', $from)->where('created_at', '<', $to);
        foreach (['category', 'priority', 'status'] as $filter) {
            if (!empty($f[$filter])) $query->where($filter, $f[$filter]);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (SupportTicket $ticket) => [
                'ticket_number' => $ticket->ticket_number,
                'category' => $ticket->category,
                'priority' => $ticket->priority,
                'status' => $ticket->status,
                'created_at' => $ticket->created_at?->toIso8601String(),
            ]);
    }

    private function bounds(array $f): array
    {
        $tz = $f['timezone'];
        $now = CarbonImmutable::now($tz);
        [$start, $lastDay] = match ($f['period']) {
            '7d' => [$now->startOfDay()->subDays(6), $now->startOfDay()],
            '90d' => [$now->startOfDay()->subDays(89), $now->startOfDay()],
            '12m' => [$now->startOfMonth()->subMonths(11), $now->startOfMonth()],
            'custom' => [CarbonImmutable::parse($f['from'], $tz)->startOfDay(), CarbonImmutable::parse($f['to'], $tz)->startOfDay()],
            default => [$now->startOfDay()->subDays(29), $now->startOfDay()],
        };
        return [$start, $lastDay->addDay()];
    }

    private function series(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $end, string $timezone, string $group): array
    {
        $buckets = [];
        $cursor = match ($group) {
            'week' => $start->startOfWeek(),
            'month' => $start->startOfMonth(),
            default => $start->startOfDay(),
        };
        $last = $end->subSecond();
        while ($cursor <= $last) {
            $key = $this->bucketKey($cursor, $group);
            $buckets[$key] ??= 0;
            $cursor = match ($group) {
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonth(),
                default => $cursor->addDay(),
            };
        }

        $fromUtc = $start->setTimezone('UTC')->toDateTimeString();
        $toUtc = $end->setTimezone('UTC')->toDateTimeString();
        $sourceTimezone = (string) config('app.timezone', 'UTC');
        foreach ((clone $query)->select($column)->where($column, '>=', $fromUtc)->where($column, '<', $toUtc)->orderBy($column)->cursor() as $row) {
            $date = CarbonImmutable::parse($row->{$column}, $sourceTimezone)->setTimezone($timezone);
            $key = $this->bucketKey($date, $group);
            if (array_key_exists($key, $buckets)) $buckets[$key]++;
        }

        return collect($buckets)->map(fn ($value, $key) => [
            'period' => $key,
            'value' => (int) $value,
        ])->values()->all();
    }

    private function bucketKey(CarbonImmutable $date, string $group): string
    {
        return match ($group) {
            'week' => $date->startOfWeek()->format('o-\WW'),
            'month' => $date->format('Y-m'),
            default => $date->format('Y-m-d'),
        };
    }
}
