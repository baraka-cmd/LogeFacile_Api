<?php

namespace App\Policies;

use App\Models\ListingReview;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ListingReviewPolicy
{
    public function viewOwner(User $user, ListingReview $review): Response
    {
        return $review->listing()->withTrashed()->where('owner_id', $user->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function report(User $user, ListingReview $review): Response
    {
        if ($review->status !== 'published') {
            return Response::deny('Seuls les avis publiés peuvent être signalés.');
        }

        return $review->tenant_id !== $user->id
            ? Response::allow()
            : Response::deny('Vous ne pouvez pas signaler votre propre avis.');
    }

    public function viewAdmin(User $user, ListingReview $review): Response
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.listing_reviews.view_details', 'admin.listing_reviews.view', 'moderate-review'])
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewHistory(User $user, ListingReview $review): Response
    {
        return $user->isAdmin() || $user->hasPermission('admin.listing_reviews.view_history')
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewReports(User $user, ListingReview $review): Response
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.listing_reviews.view_reports', 'admin.listing_reviews.view', 'moderate-review'])
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewSensitiveData(User $user, ListingReview $review): Response
    {
        return $user->isAdmin() || $user->hasPermission('admin.listing_reviews.view_sensitive_data')
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function hide(User $user, ListingReview $review): Response
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.listing_reviews.hide', 'moderate-review'])
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function restore(User $user, ListingReview $review): Response
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.listing_reviews.restore', 'moderate-review'])
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function moderate(User $user, ListingReview $review): Response
    {
        return $user->isAdmin() || $user->hasAnyPermission(['admin.listing_reviews.moderate', 'moderate-review'])
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function respond(User $user, ListingReview $review): Response
    {
        if ($review->status !== 'published') {
            return Response::deny('Seuls les avis publiés peuvent recevoir une réponse.');
        }

        return $review->listing()->withTrashed()->where('owner_id', $user->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
