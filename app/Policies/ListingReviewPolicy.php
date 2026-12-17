<?php

namespace App\Policies;

use App\Models\ListingReview;
use App\Models\User;

class ListingReviewPolicy
{
    public function respond(User $user, ListingReview $review): bool
    {
        return $review->status === 'published'
            && $review->listing()->where('owner_id', $user->id)->exists();
    }
}
