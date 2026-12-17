<?php

namespace App\Policies;

use App\Models\Listing;
use App\Models\User;

class ListingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner();
    }

    public function view(User $user, Listing $listing): bool
    {
        return $user->isAdmin() || $listing->owner_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Listing $listing): bool
    {
        return $user->isOwner() && $listing->owner_id === $user->id;
    }

    public function delete(User $user, Listing $listing): bool
    {
        return $user->isOwner() && $listing->owner_id === $user->id;
    }

    public function restore(User $user, Listing $listing): bool
    {
        return $user->isAdmin()
            || ($user->isOwner() && $listing->owner_id === $user->id);
    }
}
