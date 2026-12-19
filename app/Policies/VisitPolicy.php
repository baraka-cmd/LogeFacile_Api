<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Visit;

class VisitPolicy
{
    public function view(User $user, Visit $visit): bool
    {
        return $this->isParticipant($user, $visit);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(['tenant', 'client']);
    }

    public function accept(User $user, Visit $visit): bool
    {
        return $user->id === $visit->owner_id
            && $visit->status === 'pending';
    }

    public function reject(User $user, Visit $visit): bool
    {
        return $this->accept($user, $visit);
    }

    public function confirm(User $user, Visit $visit): bool
    {
        if ($user->id === $visit->tenant_id) {
            return $visit->status === 'awaiting_tenant_confirmation'
                || (
                    $visit->status === 'reschedule_pending'
                    && $visit->proposed_by === $visit->owner_id
                );
        }

        return $user->id === $visit->owner_id
            && $visit->status === 'reschedule_pending'
            && $visit->proposed_by === $visit->tenant_id;
    }

    public function proposeTime(User $user, Visit $visit): bool
    {
        if ($visit->status === 'pending') {
            return $user->id === $visit->owner_id;
        }

        if ($visit->status === 'awaiting_tenant_confirmation') {
            return $user->id === $visit->tenant_id;
        }

        return $visit->status === 'confirmed'
            && $this->isParticipant($user, $visit);
    }

    public function declineProposal(User $user, Visit $visit): bool
    {
        return $this->isParticipant($user, $visit)
            && in_array($visit->status, [
                'awaiting_tenant_confirmation',
                'reschedule_pending',
            ], true)
            && $visit->proposed_by !== $user->id;
    }

    public function cancel(User $user, Visit $visit): bool
    {
        return $this->isParticipant($user, $visit)
            && in_array($visit->status, [
                'pending',
                'awaiting_tenant_confirmation',
                'reschedule_pending',
                'confirmed',
            ], true);
    }

    public function complete(User $user, Visit $visit): bool
    {
        return $user->id === $visit->owner_id
            && $visit->status === 'confirmed';
    }

    public function markNoShow(User $user, Visit $visit): bool
    {
        return $this->complete($user, $visit);
    }

    public function adminViewAny(User $user): bool
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.visits.view']);
    }

    public function adminView(User $user, Visit $visit): bool
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.visits.view_details']);
    }

    public function adminViewHistory(User $user, Visit $visit): bool
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.visits.view_history']);
    }

    public function adminViewSensitiveDetails(User $user, Visit $visit): bool
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.visits.view_sensitive_details']);
    }

    private function isParticipant(User $user, Visit $visit): bool
    {
        return $user->id === $visit->tenant_id
            || $user->id === $visit->owner_id;
    }
}
