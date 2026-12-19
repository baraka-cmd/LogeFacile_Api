<?php

namespace App\\Policies;

use App\\Models\\Listing;
use App\\Models\\User;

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

    public function adminViewAny(User $user): bool
    {
        return $this->adminCan($user, 'admin.listings.view');
    }

    public function adminView(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.view_details');
    }

    public function review(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.review');
    }

    public function flag(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.flag');
    }

    public function remove(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.remove');
    }

    public function reinstate(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.reinstate');
    }

    public function viewHistory(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.history.view');
    }

    public function viewReports(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.reports.view');
    }

    public function manageReports(User $user, Listing $listing): bool
    {
        return $this->adminCan($user, 'admin.listings.reports.manage');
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
        return $user->isOwner() && $listing->owner_id === $user->id;
    }

    private function adminCan(User $user, string $permission): bool
    {
        return $user->isAdmin()
            || ($user->hasRole('admin_staff') && (\n                $user->hasPermission($permission)\n                || $user->hasPermission('admin.listings.manage')\n            ));
    }
}
