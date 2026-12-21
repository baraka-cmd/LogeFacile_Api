<?php

namespace App\Services;

use App\Models\Admin\AdminLog;
use App\Models\Listing;
use App\Models\ListingModerationEvent;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\VisitStatusHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminPropertyReportService
{
    public function report(string $name, array $filters, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $data = match ($name) {
            'users' => $this->users($filters, $from, $to),
            'listings' => $this->listings($filters, $from, $to),
            'visits' => $this->visits($filters, $from, $to),
            'reviews' => $this->reviews($filters, $from, $to),
            'support' => $this->support($filters, $from, $to),
            default => $this->overview($filters, $from, $to),
        };

        $data['definitions'] = $data['definitions'] ?? [];
        $data['unavailable_metrics'] = $data['unavailable_metrics'] ?? [];
        $data['series'] = $data['series'] ?? [];
        $data['breakdown'] = $data['breakdown'] ?? [];
        $data['rows'] = $data['rows'] ?? [];
        if ($name !== 'overview' && isset($data['summary'])) {
            $periodMetrics = [
                'users' => ['registrations', 'tenant_registrations', 'owner_registrations', 'suspension_events', 'reactivation_events'],
                'listings' => ['listings_created', 'removed_by_admin_events'],
                'visits' => ['requests_received', 'confirmations', 'completed_events', 'cancellations', 'expirations', 'rejections', 'no_show_declared', 'open_disputes', 'no_show_contested', 'no_show_confirmed'],
                'reviews' => ['reviews_created', 'published_reviews', 'average_published_rating', 'open_reports', 'hidden_reviews', 'reported_reviews', 'owner_responses', 'average_owner_response_hours'],
                'support' => ['tickets_created', 'resolved_in_period', 'average_first_response_hours', 'average_resolution_hours'],
            ][$name];
            $seconds = $to->getTimestamp() - $from->getTimestamp() + 1;
            $previousTo = $from->subSecond();
            $previousFrom = $previousTo->subSeconds($seconds - 1);
            $previous = match ($name) {
                'users' => $this->users($filters, $previousFrom, $previousTo)['summary'],
                'listings' => $this->listings($filters, $previousFrom, $previousTo)['summary'],
                'visits' => $this->visits($filters, $previousFrom, $previousTo)['summary'],
                'reviews' => $this->reviews($filters, $previousFrom, $previousTo)['summary'],
                'support' => $this->support($filters, $previousFrom, $previousTo)['summary'],
            };
            $metrics = [];
            foreach ($data['summary'] as $key => $value) {
                if (!in_array($key, $periodMetrics, true) || !is_numeric($value)) continue;
                $old = is_numeric($previous[$key] ?? null) ? (float) $previous[$key] : 0.0;
                $current = (float) $value;
                $metrics[$key] = [
                    'current' => $value,
                    'previous' => $old,
                    'change_percent' => $old == 0.0 ? null : round((($current - $old) / $old) * 100, 2),
                ];
            }
            $data['comparison'] = ['metrics' => $metrics, 'basis' => 'Durée précédente identique, bornes UTC dérivées de la période sélectionnée.'];
        }
        return $data;
    }

    private function users(array $f, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $users = User::query()->when($f['role'] ?? null, fn ($q, $role) => $q->whereHas('roles', fn ($r) => $r->where('roles.name', $role)))
            ->when($f['status'] ?? null, function ($q, $status) {
                if ($status === 'active') {
                    $q->where('is_active', true)->where(fn ($statusQuery) => $statusQuery->where('account_status', 'active')->orWhereNull('account_status'));
                } else {
                    $q->where('account_status', $status);
                }
            });
        $registered = (clone $users)->whereBetween('created_at', [$from, $to]);
        $periodIds = (clone $registered)->select('users.id');
        $events = AdminLog::query()->where('module', 'users')->whereBetween('created_at', [$from, $to])
            ->whereIn('action', ['suspend_user', 'unsuspend_user']);
        $rows = (clone $registered)->select(['id', 'name', 'account_status', 'created_at'])
            ->with('roles:id,name')->orderByDesc('created_at');
        $daily = $this->series(clone $registered, $f['group_by'] ?? 'day');
        return [
            'summary' => [
                'registrations' => (clone $registered)->count(),
                'tenant_registrations' => (clone $registered)->whereHas('roles', fn ($q) => $q->whereIn('roles.name', ['tenant', 'client']))->count(),
                'owner_registrations' => (clone $registered)->whereHas('roles', fn ($q) => $q->whereIn('roles.name', ['owner', 'seller']))->count(),
                'authorized_accounts' => (clone $users)->where('is_active', true)->where(fn ($q) => $q->whereNull('account_status')->orWhere('account_status', 'active'))->count(),
                'suspension_events' => (clone $events)->where('action', 'suspend_user')->count(),
                'reactivation_events' => (clone $events)->where('action', 'unsuspend_user')->count(),
                'unique_accounts_with_platform_roles' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('roles.name', ['owner', 'seller', 'tenant', 'client']))->count(),
            ],
            'series' => $daily->map(fn ($r) => ['period' => $r->period, 'value' => (int) $r->value])->all(),
            'breakdown' => ['roles' => $this->roleBreakdown($periodIds)],
            'rows' => $rows->paginate($f['per_page'])->toArray(),
            'definitions' => ['authorized_accounts' => 'Comptes non désactivés dont le statut est active ou historique nul.', 'registrations' => 'Comptes créés dans la période; les répartitions par rôle peuvent se chevaucher.', 'suspension_events' => 'Événements d’audit admin_logs disponibles depuis la mise en place de la journalisation.'],
            'unavailable_metrics' => ['user_activity' => 'Aucun journal complet d’activité utilisateur n’est disponible.', 'historic_status_before_admin_logs' => 'Les suspensions antérieures aux journaux d’administration ne peuvent pas être reconstituées.'],
        ];
    }

    private function roleBreakdown($periodIds): array
    {
        $result = [];
        foreach (['tenant' => ['tenant', 'client'], 'owner' => ['owner', 'seller']] as $label => $roles) {
            $result[] = ['label' => $label, 'value' => User::query()->whereIn('id', $periodIds)->whereHas('roles', fn ($q) => $q->whereIn('roles.name', $roles))->count()];
        }
        return $result;
    }

    private function listings(array $f, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = Listing::withTrashed()->when($f['property_type'] ?? null, fn ($q, $v) => $q->where('property_type', $v))
            ->when($f['publication_status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['availability_status'] ?? null, fn ($q, $v) => $q->where('availability_status', $v))
            ->when($f['moderation_status'] ?? null, fn ($q, $v) => $q->where('moderation_status', $v))
            ->when($f['neighborhood'] ?? null, fn ($q, $v) => $q->where('neighborhood', $v));
        $created = (clone $base)->whereBetween('created_at', [$from, $to]);
        $events = ListingModerationEvent::query()->whereBetween('created_at', [$from, $to]);
        $removedEvents = (clone $events)->where('action', 'remove')->count();
        $series = $this->series(clone $created, $f['group_by'] ?? 'day');
        $rows = (clone $created)->select(['id', 'title', 'property_type', 'neighborhood', 'status', 'moderation_status', 'availability_status', 'created_at'])->orderByDesc('created_at');
        return [
            'summary' => [
                'listings_created' => (clone $created)->count(),
                'removed_by_admin_events' => $removedEvents,
                'currently_published' => (clone $base)->published()->count(),
                'available_now' => (clone $base)->published()->where('availability_status', 'available')->count(),
                'rented_now' => (clone $base)->where('availability_status', 'rented')->count(),
            ],
            'series' => $series->map(fn ($r) => ['period' => $r->period, 'value' => (int) $r->value])->all(),
            'breakdown' => [
                'by_neighborhood' => $this->listingBreakdown(clone $base, 'neighborhood'),
                'by_property_type' => $this->listingBreakdown(clone $base, 'property_type'),
            ],
            'rows' => $rows->paginate($f['per_page'])->toArray(),
            'definitions' => ['listings_created' => 'Annonces dont created_at tombe dans la période.', 'published_events' => 'Transitions publish enregistrées dans listing_moderation_events; les publications propriétaires sans événement dédié ne sont pas reconstituables.', 'currently_published' => 'État actuel status=published et modération publiable.'],
            'unavailable_metrics' => [
                'published_events' => 'published_at ne conserve pas l’historique des republications et le flux de publication propriétaire ne journalise pas chaque transition.',
                'voluntary_unpublishes' => 'Aucun historique complet des dépublications volontaires n’existe; aucune approximation n’est présentée.',
            ],
        ];
    }

    private function listingBreakdown(Builder $query, string $column): array
    {
        return $query->whereNotNull($column)->where($column, '<>', '')
            ->selectRaw("$column as label, COUNT(*) as value")->groupBy($column)->orderByDesc('value')->limit(30)->get()->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value])->all();
    }

    private function visits(array $f, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $visits = Visit::query()->when($f['listing_id'] ?? null, fn ($q, $id) => $q->where('listing_id', $id))
            ->when($f['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $created = (clone $visits)->whereBetween('created_at', [$from, $to]);
        $transitions = VisitStatusHistory::query()->whereBetween('created_at', [$from, $to])
            ->when($f['status'] ?? null, fn ($q, $status) => $q->where('new_status', $status));
        $byStatus = (clone $visits)->selectRaw('status as label, COUNT(*) as value')->groupBy('status')->orderBy('status')->get()->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->value])->all();
        $series = $this->series(clone $created, $f['group_by'] ?? 'day');
        return [
            'summary' => [
                'requests_received' => (clone $created)->count(),
                'confirmations' => (clone $transitions)->where('new_status', 'confirmed')->count(),
                'completed_events' => (clone $transitions)->where('new_status', 'completed')->count(),
                'cancellations' => (clone $transitions)->where('new_status', 'cancelled')->count(),
                'expirations' => (clone $transitions)->where('new_status', 'expired')->count(),
                'rejections' => (clone $transitions)->where('new_status', 'rejected')->count(),
                'no_show_declared' => (clone $transitions)->where('new_status', 'no_show')->count(),
                'open_disputes' => VisitDispute::query()->whereIn('status', ['open', 'under_review', 'awaiting_response', 'awaiting_evidence', 'escalated'])->whereBetween('created_at', [$from, $to])->count(),
                'no_show_contested' => VisitDispute::query()->where('category', 'no_show_contested')->whereBetween('created_at', [$from, $to])->count(),
                'no_show_confirmed' => VisitDispute::query()->where('category', 'no_show_contested')->where('resolution_type', 'substantiated')->whereBetween('resolved_at', [$from, $to])->count(),
                'confirmed_currently' => (clone $visits)->where('status', 'confirmed')->count(),
            ],
            'series' => $series->map(fn ($r) => ['period' => $r->period, 'value' => (int) $r->value])->all(),
            'breakdown' => ['by_status_current' => $byStatus],
            'rows' => (clone $created)->select(['id', 'reference', 'listing_id', 'status', 'requested_for', 'created_at'])->orderByDesc('created_at')->paginate($f['per_page'])->toArray(),
            'definitions' => ['requests_received' => 'Visites créées pendant la période, une fois par identifiant.', 'confirmations' => 'Transitions vers confirmed depuis visit_status_histories.', 'no_show_declared' => 'Transitions vers no_show; déclaration non assimilée à une décision de contestation.', 'open_disputes' => 'Dossiers de contestation créés pendant la période, dans un statut opérationnel ouvert.'],
        ];
    }

    private function reviews(array $f, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $reviews = ListingReview::query()->when($f['listing_id'] ?? null, fn ($q, $id) => $q->where('listing_id', $id))
            ->when($f['rating'] ?? null, fn ($q, $rating) => $q->where('rating', $rating))
            ->when($f['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $created = (clone $reviews)->whereBetween('created_at', [$from, $to]);
        $published = (clone $created)->where('status', 'published');
        $ratings = (clone $published)->selectRaw('rating as label, COUNT(*) as value')->groupBy('rating')->orderBy('rating')->get()->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all();
        return [
            'summary' => [
                'reviews_created' => (clone $created)->count(),
                'published_reviews' => (clone $published)->count(),
                'average_published_rating' => round((float) ((clone $published)->avg('rating') ?? 0), 2),
                'open_reports' => ListingReviewReport::query()->whereIn('status', ['open', 'under_review', 'escalated'])->whereBetween('created_at', [$from, $to])->count(),
                'hidden_reviews' => (clone $created)->where('status', 'hidden')->count(),
                'reported_reviews' => ListingReviewReport::query()->whereBetween('created_at', [$from, $to])->distinct('listing_review_id')->count('listing_review_id'),
                'owner_responses' => (clone $published)->whereHas('response')->count(),
                'average_owner_response_hours' => $this->averageResponseHours($published),
            ],
            'breakdown' => ['published_by_rating' => $ratings],
            'series' => $this->series(clone $published, $f['group_by'] ?? 'day')->map(fn ($r) => ['period' => $r->period, 'value' => (int) $r->value])->all(),
            'rows' => (clone $created)->select(['id', 'listing_id', 'rating', 'status', 'created_at'])->orderByDesc('created_at')->paginate($f['per_page'])->toArray(),
            'definitions' => ['average_published_rating' => 'Moyenne calculée uniquement sur les avis publiés créés dans la période.', 'open_reports' => 'Signalements d’avis ouverts créés dans la période.'],
        ];
    }

    private function averageResponseHours(Builder $reviews): ?float
    {
        $seconds = DB::connection()->getDriverName() === 'sqlite'
            ? '(julianday(response.created_at) - julianday(listing_reviews.created_at)) * 86400'
            : 'TIMESTAMPDIFF(SECOND, listing_reviews.created_at, response.created_at)';
        $reviewIds = (clone $reviews)->select('listing_reviews.id');
        $rows = ListingReview::query()->join('listing_review_responses as response', 'response.listing_review_id', '=', 'listing_reviews.id')
            ->whereIn('listing_reviews.id', $reviewIds)->selectRaw("AVG($seconds) as seconds")->value('seconds');
        return $rows === null ? null : round(max(0, (float) $rows / 3600), 2);
    }

    private function support(array $f, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tickets = SupportTicket::query()->when($f['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v));
        $created = (clone $tickets)->whereBetween('created_at', [$from, $to]);
        $firstResponse = TicketMessage::query()->where('sender_type', 'admin')->selectRaw('ticket_id, MIN(created_at) as first_at')->groupBy('ticket_id');
        $secondsExpr = DB::connection()->getDriverName() === 'sqlite'
            ? '(julianday(first_response.first_at) - julianday(support_tickets.created_at)) * 86400'
            : 'TIMESTAMPDIFF(SECOND, support_tickets.created_at, first_response.first_at)';
        $responseSeconds = (clone $created)->joinSub($firstResponse, 'first_response', fn ($j) => $j->on('first_response.ticket_id', '=', 'support_tickets.id'))
            ->selectRaw("AVG($secondsExpr) as seconds")->value('seconds');
        $resolutionExpr = DB::connection()->getDriverName() === 'sqlite'
            ? '(julianday(resolved_at) - julianday(created_at)) * 86400'
            : 'TIMESTAMPDIFF(SECOND, created_at, resolved_at)';
        $resolutionSeconds = (clone $created)->whereNotNull('resolved_at')->selectRaw("AVG($resolutionExpr) as seconds")->value('seconds');
        return [
            'summary' => [
                'tickets_created' => (clone $created)->count(),
                'open_now' => SupportTicket::query()->whereIn('status', ['open', 'pending', 'reopened'])->count(),
                'urgent_open_now' => SupportTicket::query()->where('priority', 'urgent')->whereNotIn('status', ['resolved', 'closed'])->count(),
                'resolved_in_period' => (clone $tickets)->whereBetween('resolved_at', [$from, $to])->count(),
                'average_first_response_hours' => $responseSeconds === null ? null : round(max(0, (float) $responseSeconds / 3600), 2),
                'average_resolution_hours' => $resolutionSeconds === null ? null : round(max(0, (float) $resolutionSeconds / 3600), 2),
            ],
            'breakdown' => [
                'by_status_current' => $this->ticketBreakdown(clone $tickets, 'status'),
                'by_category' => $this->ticketBreakdown(clone $created, 'category'),
                'by_priority' => $this->ticketBreakdown(clone $created, 'priority'),
            ],
            'series' => $this->series(clone $created, $f['group_by'] ?? 'day')->map(fn ($r) => ['period' => $r->period, 'value' => (int) $r->value])->all(),
            'rows' => (clone $created)->select(['id', 'ticket_number', 'category', 'priority', 'status', 'created_at', 'resolved_at'])->orderByDesc('created_at')->paginate($f['per_page'])->toArray(),
            'definitions' => ['resolved_in_period' => 'Tickets dont resolved_at est inclus dans la période, pas tous les tickets au statut résolu.', 'average_first_response_hours' => 'Délai entre création du ticket et premier message sender_type=admin; tickets sans réponse exclus.'],
        ];
    }

    private function ticketBreakdown(Builder $query, string $column): array
    {
        return $query->selectRaw("$column as label, COUNT(*) as value")->groupBy($column)->orderBy($column)->get()->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->all();
    }

    private function series(Builder $query, string $groupBy)
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $expression = match ($groupBy) {
            'month' => $sqlite ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')",
            'week' => $sqlite ? "strftime('%Y-W%W', created_at)" : "DATE_FORMAT(created_at, '%x-W%v')",
            default => $sqlite ? "strftime('%Y-%m-%d', created_at)" : 'DATE(created_at)',
        };
        return $query->selectRaw("$expression as period, COUNT(*) as value")
            ->groupBy('period')->orderBy('period')->get()
            ->map(fn ($row) => (object) ['period' => $row->period, 'value' => (int) $row->value]);
    }

    private function overview(array $f, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $users = $this->users($f, $from, $to)['summary'];
        $listings = $this->listings($f, $from, $to)['summary'];
        $visits = $this->visits($f, $from, $to)['summary'];
        $reviews = $this->reviews($f, $from, $to)['summary'];
        $support = $this->support($f, $from, $to)['summary'];
        return [
            'reports' => compact('users', 'listings', 'visits', 'reviews', 'support'),
            'summary' => [
                'new_owners' => $users['owner_registrations'],
                'new_tenants' => $users['tenant_registrations'],
                'listings_created' => $listings['listings_created'],
                'listings_published' => $listings['currently_published'],
                'available_listings' => $listings['available_now'],
                'rented_listings' => $listings['rented_now'],
                'removed_listings' => $listings['removed_by_admin_events'],
                'visits_created' => $visits['requests_received'],
                'visits_completed' => $visits['completed_events'],
                'visits_no_show' => $visits['no_show_declared'],
                'reviews_created' => $reviews['reviews_created'],
                'published_reviews' => $reviews['published_reviews'],
                'average_published_rating' => $reviews['average_published_rating'],
                'review_reports_open' => $reviews['open_reports'],
                'support_open' => $support['open_now'],
                'support_urgent' => $support['urgent_open_now'],
                'support_created' => $support['tickets_created'],
            ],
            'listings_by_moderation_status' => Listing::withTrashed()->selectRaw('moderation_status, COUNT(*) as total')->groupBy('moderation_status')->pluck('total', 'moderation_status')->map(fn ($v) => (int) $v),
            'visits_by_status' => Visit::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($v) => (int) $v),
            'support_by_status' => SupportTicket::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($v) => (int) $v),
            'published_reviews_by_rating' => ListingReview::query()->where('status', 'published')->selectRaw('rating, COUNT(*) as total')->groupBy('rating')->pluck('total', 'rating')->map(fn ($v) => (int) $v),
        ];
    }
}
