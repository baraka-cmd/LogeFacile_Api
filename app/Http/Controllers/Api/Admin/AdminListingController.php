<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ModerateListingRequest;
use App\Http\Resources\Api\Admin\AdminListingResource;
use App\Models\Listing;
use App\Services\AdminListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminListingController extends Controller
{
    public function __construct(private readonly AdminListingService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'in:draft,published,rented'],
            'availability_status' => ['nullable', 'string', 'in:available,rented'],
            'moderation_status' => ['nullable', 'string', 'in:normal,flagged,removed'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Listing::query()->with(['owner.profile', 'image']);

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $matchingTypes = collect(Listing::PROPERTY_TYPES)
                ->filter(fn (string $type) => Str::contains(
                    Str::lower(match ($type) {
                        'apartment' => 'Appartement',
                        'house' => 'Maison',
                        'studio' => 'Studio',
                        'villa' => 'Villa',
                    }),
                    Str::lower($search),
                ))
                ->values()
                ->all();

            $query->where(function ($builder) use ($pattern, $matchingTypes) {
                $builder->where('title', 'like', $pattern)
                    ->orWhere('neighborhood', 'like', $pattern)
                    ->orWhere('description', 'like', $pattern);
                if ($matchingTypes !== []) {
                    $builder->orWhereIn('property_type', $matchingTypes);
                }
            });
        }

        if (! empty($filters['status'])) {
            $query->where(
                $filters['status'] === 'rented' ? 'availability_status' : 'status',
                $filters['status'] === 'rented' ? 'rented' : $filters['status'],
            );
        }

        if (! empty($filters['availability_status'])) {
            $query->where('availability_status', $filters['availability_status']);
        }

        if (! empty($filters['moderation_status'])) {
            $query->where('moderation_status', $filters['moderation_status']);
        }

        $listings = $query->latest()->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Annonces récupérées.',
            'data' => AdminListingResource::collection($listings->items()),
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

    public function show(Listing $listing): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Annonce récupérée.',
            'data' => new AdminListingResource(
                $listing->load(['owner.profile', 'image']),
            ),
        ]);
    }

    public function moderate(
        ModerateListingRequest $request,
        Listing $listing,
    ): JsonResponse {
        abort_unless(
            $request->user()->isAdmin()
            || $request->user()->hasAnyPermission(['admin.listings.moderate', 'admin.listings.manage']),
            403,
            'Vous ne disposez pas de la permission de modération des annonces.',
        );

        $listing = $this->service->moderate(
            $listing,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Annonce modérée avec succès.',
            'data' => new AdminListingResource($listing),
        ]);
    }
}
