<?php

namespace App\Policies;

use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Models\User;

class OwnerVerificationCasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->hasPermission('admin.owners.verification.view');
    }

    public function view(User $user, OwnerVerificationCase $case): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->hasPermission('admin.owners.verification.view');
    }

    public function viewHistory(User $user, OwnerVerificationCase $case): bool
    {
        return $user->isAdmin()
            || (
                $user->hasPermission('admin.owners.verification.view')
                && $user->hasPermission('admin.owners.verification.history.view')
            );
    }

    public function assign(User $user, ?OwnerVerificationCase $case = null): bool
    {
        return $user->isAdmin() || $user->hasPermission('admin.owners.verification.assign');
    }

    public function review(User $user, OwnerVerificationCase $case): bool
    {
        return $user->isAdmin() || (
            $user->hasPermission('admin.owners.verification.review')
            && (
                (int) $case->assigned_to === (int) $user->id
                || ($case->assigned_to === null && $user->hasPermission('admin.owners.verification.assign'))
            )
        );
    }

    public function correct(User $user, OwnerVerificationCase $case): bool
    {
        return $user->isAdmin() || (
            $user->hasPermission('admin.owners.verification.correct')
            && (int) $case->assigned_to === (int) $user->id
        );
    }

    public function approve(User $user, OwnerVerificationCase $case): bool
    {
        return $user->isAdmin() || (
            $user->hasPermission('admin.owners.verification.approve')
            && (int) $case->assigned_to === (int) $user->id
        );
    }

    public function reverify(User $user, OwnerVerificationCase $case): bool
    {
        return $user->isAdmin() || $user->hasPermission('admin.owners.verification.reverify');
    }

    public function reject(User $user, OwnerVerificationCase $case): bool
    {
        return $user->isAdmin() || (
            $user->hasPermission('admin.owners.verification.reject')
            && (int) $case->assigned_to === (int) $user->id
        );
    }

    public function viewDocument(User $user, OwnerVerificationCase $case, OwnerVerificationDocument $document): bool
    {
        return (int) $document->verification_case_id === (int) $case->id
            && ($user->isAdmin() || (
                $user->hasPermission('admin.owners.verification.documents.view')
                && (int) $case->assigned_to === (int) $user->id
            ));
    }
}
