<?php

namespace App\Services\Admin;

use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AdminVisitService
{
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
            'listing', 'tenant.profile', 'owner.profile',
            'disputes' => fn ($q) => $q->latest('created_at'),
        ])->orderByDesc('created_at');

        return ['summary' => $summary, 'visits' => $query->paginate($filters['per_page'] ?? 25)];
    }

    public function find(Visit $visit, ?User $actor = null): Visit
    {
        $relations = [
            'listing', 'tenant.profile', 'owner.profile', 'histories.actor.profile',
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