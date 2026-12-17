<?php

namespace App\Policies;

use App\Models\ListingReview;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ListingReviewPolicy
{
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
