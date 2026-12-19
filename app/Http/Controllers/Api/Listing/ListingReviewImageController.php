<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\ListingReviewImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListingReviewImageController extends Controller
{
    public function show(Request $request, ListingReviewImage $image): StreamedResponse
    {
        $image->loadMissing('review');
        $review = $image->review;

        abort_unless($review !== null, 404);

        $listingIsPublic = $review->listing?->isVisibleInCatalog() ?? false;

        if ($review->status !== 'published' || ! $listingIsPublic) {
            $user = Auth::guard('sanctum')->user() ?? $request->user();

            abort_unless(
                $user !== null && Gate::forUser($user)->allows('viewSensitiveData', $review),
                404,
            );

            AdminLog::log(
                $user,
                'view_listing_review_sensitive_media',
                'listing_reviews',
                'Consultation d’un média privé associé à un avis immobilier.',
                null,
                ['review_id' => $review->id, 'image_id' => $image->id],
            );
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($image->image_path), 404);

        return $disk->response($image->image_path);
    }
}
