<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOwnerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:active,deactivated,suspended,banned'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = User::query()
            ->whereHas('roles', fn ($roles) => $roles
                ->where('roles.name', 'owner')
                ->where('roles.is_active', true))
            ->with('profile')
            ->withCount([
                'listings',
                'visitsAsOwner',
            ])
            ->orderByDesc('created_at');

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($users) use ($search) {
                $users->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('profile', fn ($profiles) => $profiles
                        ->where('phone', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['status'])) {
            $query->where('account_status', $filters['status']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $owners = $query->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );

        return response()->json([
            'success' => true,
            'data' => $owners->getCollection()->map(fn (User $owner) => $this->ownerPayload($owner)),
            'pagination' => [
                'total' => $owners->total(),
                'current_page' => $owners->currentPage(),
                'last_page' => $owners->lastPage(),
                'has_more' => $owners->hasMorePages(),
            ],
        ]);
    }

    public function show(int $ownerId): JsonResponse
    {
        $owner = User::query()
            ->whereHas('roles', fn ($roles) => $roles
                ->where('roles.name', 'owner')
                ->where('roles.is_active', true))
            ->with('profile')
            ->withCount(['listings', 'visitsAsOwner'])
            ->findOrFail($ownerId);

        $listings = Listing::withTrashed()
            ->where('owner_id', $owner->id)
            ->with('image')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Listing $listing) => [
                'id' => $listing->id,
                'title' => $listing->title,
                'neighborhood' => $listing->neighborhood,
                'monthly_rent' => $listing->monthly_rent,
                'currency' => $listing->currency,
                'status' => $listing->status,
                'moderation_status' => $listing->moderation_status,
                'deleted_at' => $listing->deleted_at?->toISOString(),
                'photo_url' => $listing->image?->url,
                'created_at' => $listing->created_at?->toISOString(),
            ]);

        $visitCounts = Visit::query()
            ->where('owner_id', $owner->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($count) => (int) $count);

        $reviewQuery = ListingReview::query()->whereHas(
            'listing',
            fn ($listingsQuery) => $listingsQuery->withTrashed()->where('owner_id', $owner->id),
        );
        $reviewStats = [
            'total' => (clone $reviewQuery)->count(),
            'published' => (clone $reviewQuery)->where('status', 'published')->count(),
            'hidden' => (clone $reviewQuery)->whereIn('status', ['hidden', 'rejected', 'removed'])->count(),
            'average_rating' => round((float) ((clone $reviewQuery)->where('status', 'published')->avg('rating') ?? 0), 2),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'owner' => $this->ownerPayload($owner),
                'listings' => $listings,
                'visits_by_status' => $visitCounts,
                'reviews' => $reviewStats,
            ],
        ]);
    }

    private function ownerPayload(User $owner): array
    {
        return [
            'id' => $owner->id,
            'name' => $owner->profile?->full_name ?: $owner->name,
            'email' => $owner->email,
            'phone' => $owner->profile?->phone,
            'city' => $owner->profile?->city,
            'country' => $owner->profile?->country,
            'is_active' => (bool) $owner->is_active,
            'account_status' => $owner->account_status,
            'listings_count' => (int) ($owner->listings_count ?? $owner->listings()->count()),
            'visits_count' => (int) ($owner->visits_as_owner_count ?? $owner->visitsAsOwner()->count()),
            'created_at' => $owner->created_at?->toISOString(),
        ];
    }
}
