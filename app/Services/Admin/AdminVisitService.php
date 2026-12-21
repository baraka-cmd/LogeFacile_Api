<?php

namespace App\Services\Admin;

use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AdminVisitService
{
    public function owners(array $filters, ?User $actor = null): LengthAwarePaginator
    {
        $canSearchPhones = $actor !== null && ($actor->isAdmin() || $actor->hasAnyPermission(['admin.visits.view_sensitive_details']));
        unset($filters['page']);
        $grouped = $this->filteredQuery($filters, $canSearchPhones)
            ->selectRaw('owner_id, COUNT(*) as visits_total')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_total")
            ->selectRaw("SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_total")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_total")
            ->groupBy('owner_id')
            ->orderByDesc('visits_total')
            ->orderBy('owner_id')
            ->paginate((int) ($filters['per_page'] ?? 25));

        $ownerIds = collect($grouped->items())->pluck('owner_id');
        $owners = User::query()->with('profile')->whereIn('id', $ownerIds)->get()->keyBy('id');
        $canViewDisputes = $actor !== null && ($actor->isAdmin() || $actor->hasAnyPermission(['admin.visit_disputes.view']));
        $disputeCounts = $canViewDisputes ? VisitDispute::query()
            ->join('visits', 'visits.id', '=', 'visit_disputes.visit_id')
            ->whereIn('visits.owner_id', $ownerIds)
            ->whereIn('visit_disputes.visit_id', $this->filteredQuery($filters, $canSearchPhones)->select('id'))
            ->selectRaw('visits.owner_id, COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN visit_disputes.status NOT IN ('resolved', 'dismissed') THEN 1 ELSE 0 END) as open_total")
            ->groupBy('visits.owner_id')
            ->get()
            ->keyBy('owner_id') : collect();
        $grouped->getCollection()->transform(function ($row) use ($owners, $disputeCounts, $canViewDisputes): array {
            $owner = $owners->get($row->owner_id);
            $disputes = $disputeCounts->get($row->owner_id);
            return [
                'owner' => $owner ? [
                    'id' => $owner->id,
                    'name' => $owner->profile?->full_name ?: $owner->name,
                    'avatar' => $owner->avatar,
                    'account_status' => $owner->account_status,
                    'is_active' => (bool) $owner->is_active,
                ] : ['id' => (int) $row->owner_id, 'name' => 'Propriétaire indisponible'],
                'visits' => [
                    'total' => (int) $row->visits_total,
                    'pending' => (int) $row->pending_total,
                    'confirmed' => (int) $row->confirmed_total,
                    'completed' => (int) $row->completed_total,
                    ...($canViewDisputes ? [
                        'disputes' => (int) ($disputes?->total ?? 0),
                        'open_disputes' => (int) ($disputes?->open_total ?? 0),
                    ] : []),
                ],
            ];
        });

        return $grouped;
    }

    public function stats(array $filters, ?User $actor = null): array
    {
        $canSearchPhones = $actor !== null && ($actor->isAdmin() || $actor->hasAnyPermission(['admin.visits.view_sensitive_details']));
        // Summary cards should follow the selected period and participant/listing
        // filters, while remaining useful when the table is filtered to one status.
        unset($filters['status'], $filters['page'], $filters['per_page']);
        $base = $this->filteredQuery($filters, $canSearchPhones);
        $summary = ['total' => (clone $base)->count()];
        foreach (Visit::STATUSES as $status) {
            $summary[$status] = (clone $base)->where('status', $status)->count();
        }
        $summary['by_status'] = collect(Visit::STATUSES)
            ->mapWithKeys(fn (string $status) => [$status => $summary[$status]])
            ->all();
        $summary['absence_reported'] = (clone $base)->whereNotNull('no_show_reported_by')->count();
        $responseTargetHours = (int) \App\Models\Admin\Setting::get('real_estate.visit_response_target_hours', 24);
        $summary['response_target_hours'] = $responseTargetHours;
        $summary['pending_response_overdue'] = (clone $base)
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subHours($responseTargetHours))
            ->count();

        if ($actor !== null && ($actor->isAdmin() || $actor->hasAnyPermission(['admin.visit_disputes.view']))) {
            $summary['open_disputes'] = VisitDispute::query()
                ->whereNotIn('status', ['resolved', 'dismissed'])
                ->whereIn('visit_id', (clone $base)->select('id'))
                ->count();
            $summary['awaiting_response'] = VisitDispute::query()
                ->whereIn('status', ['awaiting_response', 'awaiting_evidence'])
                ->whereIn('visit_id', (clone $base)->select('id'))
                ->count();
        }

        return $summary;
    }

    public function paginate(array $filters, ?User $actor = null)
    {
        $canSearchPhones = $actor !== null && ($actor->isAdmin() || $actor->hasAnyPermission(['admin.visits.view_sensitive_details']));
        $base = $this->filteredQuery($filters, $canSearchPhones);
        $summary = [
            'total' => (clone $base)->count(),
            'pending' => (clone $base)->where('status', 'pending')->count(),
            'awaiting_tenant_confirmation' => (clone $base)->where('status', 'awaiting_tenant_confirmation')->count(),
            'reschedule_pending' => (clone $base)->where('status', 'reschedule_pending')->count(),
            'confirmed' => (clone $base)->where('status', 'confirmed')->count(),
            'completed' => (clone $base)->where('status', 'completed')->count(),
            'cancelled' => (clone $base)->where('status', 'cancelled')->count(),
        ];
        if ($actor !== null && ($actor->isAdmin() || $actor->hasAnyPermission(['admin.visit_disputes.view']))) {
            $summary['open_disputes'] = VisitDispute::query()
                ->whereNotIn('status', ['resolved', 'dismissed'])
                ->whereIn('visit_id', (clone $base)->select('id'))
                ->count();
            $summary['awaiting_response'] = VisitDispute::query()
                ->whereIn('status', ['awaiting_response', 'awaiting_evidence'])
                ->whereIn('visit_id', (clone $base)->select('id'))->count();
        }

        $query = $this->filteredQuery($filters, $canSearchPhones)->with([
            'listing.image', 'tenant.profile', 'owner.profile',
            'disputes' => fn ($q) => $q->latest('created_at'),
        ])->orderByDesc('created_at');

        return ['summary' => $summary, 'visits' => $query->paginate($filters['per_page'] ?? 25)];
    }

    public function find(Visit $visit, ?User $actor = null): Visit
    {
        $relations = [
            'listing.image', 'tenant.profile', 'owner.profile', 'histories.actor.profile',
            'disputes.opener.profile', 'disputes.assignee.profile',
        ];

        // Phase 6 owns this relation. Load it only when that dependency is
        // present in the integrated application; never substitute seller KYC.
        if (
            method_exists(User::class, 'latestOwnerVerificationCase')
            && $actor
            && ($actor->isAdmin() || $actor->hasAnyPermission(['admin.owners.verification.view']))
        ) {
            $relations[] = 'owner.latestOwnerVerificationCase';
        }

        return $visit->load($relations);
    }

    private function filteredQuery(array $filters, bool $includePhoneSearch = false): Builder
    {
        $query = Visit::query();
        foreach (['status', 'owner_id', 'tenant_id', 'listing_id'] as $field) {
            if (isset($filters[$field])) $query->where($field, $filters[$field]);
        }
        if (array_key_exists('absence_reported', $filters)) {
            $reported = filter_var($filters['absence_reported'], FILTER_VALIDATE_BOOLEAN);
            $reported ? $query->whereNotNull('no_show_reported_by') : $query->whereNull('no_show_reported_by');
        }
        if (!empty($filters['date_from'])) $query->where('created_at', '>=', $filters['date_from'].' 00:00:00');
        if (!empty($filters['date_to'])) $query->where('created_at', '<=', $filters['date_to'].' 23:59:59');
        if (!empty($filters['neighborhood'])) {
            $query->whereHas('listing', fn (Builder $q) => $q->where('neighborhood', 'like', '%'.$filters['neighborhood'].'%'));
        }
        if (array_key_exists('has_dispute', $filters)) {
            $hasDispute = filter_var($filters['has_dispute'], FILTER_VALIDATE_BOOLEAN);
            if ($hasDispute) {
                $query->whereHas('disputes');
            } else {
                $query->whereDoesntHave('disputes');
            }
        }
        if (!empty($filters['assigned_to'])) {
            $query->whereHas('disputes', fn (Builder $q) => $q->where('assigned_to', $filters['assigned_to']));
        }
        if (!empty($filters['dispute_status'])) {
            $query->whereHas('disputes', fn (Builder $q) => $q->where('status', $filters['dispute_status']));
        }
        if (!empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function (Builder $q) use ($term, $includePhoneSearch) {
                $q->where('reference', 'like', '%'.$term.'%')
                    ->orWhere('id', ctype_digit($term) ? (int) $term : -1)
                    ->orWhereHas('listing', fn (Builder $l) => $l->where('title', 'like', '%'.$term.'%')->orWhere('id', ctype_digit($term) ? (int) $term : -1))
                    ->orWhereHas('tenant', fn (Builder $u) => $u->where('name', 'like', '%'.$term.'%'))
                    ->orWhereHas('owner', fn (Builder $u) => $u->where('name', 'like', '%'.$term.'%'))
                    ->orWhereHas('tenant.profile', fn (Builder $p) => $p->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'))
                    ->orWhereHas('owner.profile', fn (Builder $p) => $p->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'));
                if ($includePhoneSearch) {
                    $q->orWhereHas('tenant.profile', fn (Builder $p) => $p->where('phone', 'like', '%'.$term.'%'))
                        ->orWhereHas('owner.profile', fn (Builder $p) => $p->where('phone', 'like', '%'.$term.'%'));
                }
            });
        }
        return $query;
    }
}
