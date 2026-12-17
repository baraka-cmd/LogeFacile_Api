<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Listing\PublicListingResource;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PublicOwnerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:150'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = $this->publicOwnersQuery();
        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhereHas('profile', fn (Builder $profile) => $profile
                        ->where('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%')
                        ->orWhere('city', 'like', '%'.$search.'%')
                        ->orWhere('country', 'like', '%'.$search.'%'));
            });
        }

        $owners = $query->orderBy('name')
            ->paginate(
                (int) ($filters['per_page'] ?? 15),
                ['users.*'],
                'page',
                (int) ($filters['page'] ?? 1),
            );

        return response()->json([
            'success' => true,
            'message' => 'Propriétaires récupérés avec succès.',
            'data' => $owners->getCollection()
                ->map(fn (User $owner) => $this->ownerData($owner))
                ->values(),
            'pagination' => [
                'total' => $owners->total(),
                'count' => $owners->count(),
                'per_page' => $owners->perPage(),
                'current_page' => $owners->currentPage(),
                'last_page' => $owners->lastPage(),
                'has_more' => $owners->hasMorePages(),
            ],
        ]);
    }

    public function show(Request $request, int $owner): JsonResponse
    {
        $owner = $this->publicOwnersQuery(requireVisibleListing: false)->findOrFail($owner);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $listings = Listing::query()
            ->visibleInCatalog()
            ->where('owner_id', $owner->id)
            ->with(['image', 'owner.profile'])
            ->withCount('favorites')
            ->latest()
            ->paginate(
                (int) ($filters['per_page'] ?? 15),
                ['*'],
                'page',
                (int) ($filters['page'] ?? 1),
            );

        return response()->json([
            'success' => true,
            'message' => 'Propriétaire récupéré avec succès.',
            'data' => [
                'proprietaire' => $this->ownerData($owner),
                'annonces' => PublicListingResource::collection($listings->items()),
            ],
            'pagination' => [
                'total' => $listings->total(),
                'count' => $listings->count(),
                'per_page' => $listings->perPage(),
                'current_page' => $listings->currentPage(),
                'last_page' => $listings->lastPage(),
                'has_more' => $listings->hasMorePages(),
            ],
        ]);
    }

    private function publicOwnersQuery(bool $requireVisibleListing = true): Builder
    {
        $query = User::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->where('account_status', 'active')
                ->orWhereNull('account_status'))
            ->whereHas('roles', fn (Builder $roles) => $roles
                ->where('roles.name', 'owner')
                ->where('roles.is_active', true));

        if ($requireVisibleListing) {
            $query->whereHas('listings', fn (Builder $listings) => $listings
                ->visibleInCatalog());
        }

        return $query
            ->with('profile')
            ->withCount(['listings as listings_count' => fn (Builder $listings) => $listings
                ->visibleInCatalog()]);
    }

    private function ownerData(User $owner): array
    {
        $name = $owner->profile?->full_name;

        return [
            'id' => $owner->id,
            'name' => $name ?: $owner->name,
            'city' => $owner->profile?->city,
            'country' => $owner->profile?->country,
            'avatar_url' => $owner->profile?->avatar
                ? Storage::disk('public')->url($owner->profile->avatar)
                : null,
            // Never expose a private contact number. Public visibility is
            // evaluated server-side for every public owner response.
            'public_phone' => $owner->profile?->contact_phone_visible === true
                ? $owner->profile?->public_phone
                : null,
            'listings_count' => (int) $owner->listings_count,
        ];
    }
}
