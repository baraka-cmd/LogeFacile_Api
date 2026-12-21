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
        $stream = $disk->readStream($image->image_path);
        abort_unless(is_resource($stream), 404);

        $extension = strtolower(pathinfo($image->image_path, PATHINFO_EXTENSION));
        $contentType = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'avif' => 'image/avif',
            default => 'application/octet-stream',
        };

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
