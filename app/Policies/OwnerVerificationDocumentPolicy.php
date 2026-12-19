<?php

namespace App\Policies;

use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Models\User;

class OwnerVerificationDocumentPolicy
{
    public function view(User $user, OwnerVerificationDocument $document): bool
    {
        $case = $document->verificationCase;
        if (!$case) {
            return false;
        }

        return $user->isAdmin() || (
            $user->hasPermission('admin.owners.verification.documents.view')
            && (int) $case->assigned_to === (int) $user->id
            && $document->scan_status === 'clean'
        );
    }
}
