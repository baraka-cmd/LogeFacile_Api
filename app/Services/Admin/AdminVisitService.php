<?php

namespace App\Services\Admin;

use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AdminVisitService
{
    public function paginate(array $filters, User $actor)
    {
        $base = $this->filteredQuery($filters);
        $summary = [
            'total' => (clone $base)->count(),
            'pending' => (clone $base)->where('status', 'pending')->count(),
            'confirmed' => (clone $base)->where('status', 'confirmed')->count(),
            'completed' => (clone $base)->where('status', 'completed')->count(),
            'cancelled' => (clone $base)->where('status', 'cancelled')->count(),
            'open_disputes' => (clone $base)->whereHas('disputes', fn (Builder $q) => $q->whereNotIn('status', ['resolved', 'dismissed']))->count(),
            'awaiting_response' => VisitDispute::query()->where('status', 'awaiting_response')->count(),
        ];

        $query = $this->filteredQuery($filters)->with([
            'listing', 'tenant.profile', 'owner.profile', 'histories.actor.profile',
            'disputes' => fn (Builder $q) => $q->latest('created_at'),
        ])->orderByDesc('created_at');

        return ['summary' => $summary, 'visits' => $query->paginate($filters['per_page'] ?? 25)];
    }

    public function find(Visit $visit): Visit
    {
        return $visit->load([
            'listing', 'tenant.profile', 'owner.profile', 'histories.actor.profile',
            'disputes.opener.profile', 'disputes.assignee.profile',
        ]);
    }

    private function filteredQuery(array $filters): Builder
    {
        $query = Visit::query();
        foreach (['status', 'owner_id', 'tenant_id', 'listing_id'] as $field) {
            if (isset($filters[$field])) $query->where($field, $filters[$field]);
        }
        if (!empty($filters['date_from'])) $query->where('created_at', '>=', $filters['date_from'].' 00:00:00');
        if (!empty($filters['date_to'])) $query->where('created_at', '<=', $filters['date_to'].' 23:59:59');
        if (!empty($filters['neighborhood'])) {
            $query->whereHas('listing', fn (Builder $q) => $q->where('neighborhood', 'like', '%'.$filters['neighborhood'].'%'));
        }
        if (array_key_exists('has_dispute', $filters)) {
            $hasDispute = filter_var($filters['has_dispute'], FILTER_VALIDATE_BOOLEAN);
            if ($hasDispute) $query->whereHas('disputes', fn (Builder $q) => $q->whereNotIn('status', ['resolved', 'dismissed']));
            else $query->whereDoesntHave('disputes');
        }
        if (!empty($filters['dispute_status'])) {
            $query->whereHas('disputes', fn (Builder $q) => $q->where('status', $filters['dispute_status']));
        }
        if (!empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('reference', 'like', '%'.$term.'%')
                    ->orWhere('id', ctype_digit($term) ? (int) $term : -1)
                    ->orWhereHas('listing', fn (Builder $l) => $l->where('title', 'like', '%'.$term.'%')->orWhere('id', ctype_digit($term) ? (int) $term : -1))
                    ->orWhereHas('tenant', fn (Builder $u) => $u->where('name', 'like', '%'.$term.'%'))
                    ->orWhereHas('owner', fn (Builder $u) => $u->where('name', 'like', '%'.$term.'%'))
                    ->orWhereHas('tenant.profile', fn (Builder $p) => $p->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'))
                    ->orWhereHas('owner.profile', fn (Builder $p) => $p->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'));
            });
        }
        return $query;
    }
}