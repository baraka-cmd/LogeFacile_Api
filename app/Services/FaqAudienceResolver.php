<?php

namespace App\Services;

use App\Models\User;

class FaqAudienceResolver
{
    /**
     * @return list<string>
     */
    public function forUser(?User $user): array
    {
        $audiences = ['all'];

        if (!$user || !$user->canAccessApplication()) {
            return $audiences;
        }

        if ($user->isTenant()) {
            $audiences[] = 'tenant';
        }

        if ($user?->isOwner() || $user?->isSeller()) {
            $audiences[] = 'owner';
        }

        return $audiences;
    }
}
