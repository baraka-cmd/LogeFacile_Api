<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VisitDispute;

class VisitDisputePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.visit_disputes.view']);
    }

    public function view(User $user, VisitDispute $dispute): bool
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.visit_disputes.view']);
    }

    public function open(User $user): bool
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.visit_disputes.open']);
    }

    public function assign(User $user, VisitDispute $dispute): bool
    {
        return $user->isAdmin() || ($user->hasAnyPermission(['admin.visit_disputes.view']) && $user->hasAnyPermission(['admin.visit_disputes.assign']));
    }

    public function requestInformation(User $user, VisitDispute $dispute): bool
    {
        return $user->isAdmin() || ($user->hasAnyPermission(['admin.visit_disputes.view']) && $user->hasAnyPermission(['admin.visit_disputes.request_information']));
    }

    public function viewEvidence(User $user, VisitDispute $dispute): bool
    {
        return $user->isAdmin() || ($user->hasAnyPermission(['admin.visit_disputes.view']) && $user->hasAnyPermission(['admin.visit_disputes.view_evidence']));
    }

    public function resolve(User $user, VisitDispute $dispute): bool
    {
        return $user->isAdmin() || ($user->hasAnyPermission(['admin.visit_disputes.view']) && $user->hasAnyPermission(['admin.visit_disputes.resolve']));
    }

    public function escalate(User $user, VisitDispute $dispute): bool
    {
        return $user->isAdmin() || ($user->hasAnyPermission(['admin.visit_disputes.view']) && $user->hasAnyPermission(['admin.visit_disputes.escalate']));
    }

    public function viewParticipant(User $user, VisitDispute $dispute): bool
    {
        if (! in_array($user->id, [$dispute->visit->tenant_id, $dispute->visit->owner_id], true)) {
            return false;
        }

        if ($user->id === $dispute->opened_by || $user->id === $dispute->subject_user_id) {
            return true;
        }

        return $dispute->subject_user_id === null
            && $dispute->opener?->hasRole(['admin', 'admin_staff']) === true;
    }
}