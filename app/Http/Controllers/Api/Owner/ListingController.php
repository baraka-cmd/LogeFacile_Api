<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Listing\StoreListingRequest;
use App\Http\Requests\Api\Listing\UpdateListingAvailabilityRequest;
use App\Http\Requests\Api\Listing\UpdateListingRequest;
use App\Http\Requests\Api\Listing\UploadListingPhotoRequest;
use App\Http\Resources\Api\Listing\ListingResource;
use App\Models\Listing;
use App\Services\ListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ListingController extends Controller
{
    public function __construct(private readonly ListingService $service) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Listing::class);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:draft,published'],
            'availability_status' => ['nullable', 'string', 'in:available,rented'],
            'filter' => ['nullable', 'string', 'in:all,available,draft,rented,flagged,archived'],
            'property_type' => ['nullable', 'string', 'in:apartment,house,studio,villa'],
            'sort' => ['nullable', 'string', 'in:recent,oldest,rent_asc,rent_desc,favorites,visits'],
            'search' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $filter = $filters['filter'] ?? 'all';
        $query = ($filter === 'archived'
            ? Listing::withTrashed()->whereNotNull('deleted_at')
            : Listing::query())
            ->where('owner_id', $request->user()->id)
            ->with('image')
            ->withCount(['favorites', 'visits']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['availability_status'])) {
            $query->where('availability_status', $filters['availability_status']);
        }
        if (! empty($filters['property_type'])) {
            $query->where('property_type', $filters['property_type']);
        }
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

        switch ($filter) {
            case 'available':
                $query->where('status', 'published')
                    ->where('availability_status', 'available')
                    ->where('moderation_status', 'normal');
                break;
            case 'draft':
                $query->where('status', 'draft');
                break;
            case 'rented':
                $query->where('availability_status', 'rented');
                break;
            case 'flagged':
                // Le filtre "À vérifier" regroupe les annonces signalées et
                // celles retirées par la modération : les deux exigent un suivi.
                $query->whereIn('moderation_status', ['flagged', 'removed']);
                break;
        }

        $query = match ($filters['sort'] ?? 'recent') {
            'oldest' => $query->oldest(),
            'rent_asc' => $query->orderBy('monthly_rent')->latest(),
            'rent_desc' => $query->orderByDesc('monthly_rent')->latest(),
            'favorites' => $query->orderByDesc('favorites_count')->latest(),
            'visits' => $query->orderByDesc('visits_count')->latest(),
            default => $query->latest(),
        };
        $listings = $query->paginate((int) ($filters['per_page'] ?? 15));

        return response()->json([
            'success' => true,
            'message' => 'Annonces récupérées avec succès.',
            'data' => ListingResource::collection($listings->items()),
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

    public function store(StoreListingRequest $request): JsonResponse
    {
        Gate::authorize('create', Listing::class);
        $listing = $this->service->create(
            $request->validated(),
            $request->user()->id,
        )->load(['image', 'images'])->loadCount(['favorites', 'visits']);

        return response()->json([
            'success' => true,
            'message' => 'Annonce créée avec succès.',
            'data' => new ListingResource($listing),
        ], Response::HTTP_CREATED);
    }

    public function show(Listing $listing): JsonResponse
    {
        Gate::authorize('view', $listing);

        return response()->json([
            'success' => true,
            'message' => 'Annonce récupérée avec succès.',
            'data' => new ListingResource($listing
                ->load(['image', 'images'])
                ->loadCount(['favorites', 'visits'])),
        ]);
    }

    public function update(UpdateListingRequest $request, Listing $listing): JsonResponse
    {
        $listing = $this->service->update($listing, $request->validated())
            ->load(['image', 'images'])
            ->loadCount(['favorites', 'visits']);

        return response()->json([
            'success' => true,
            'message' => 'Annonce mise à jour avec succès.',
            'data' => new ListingResource($listing),
        ]);
    }

    public function updateAvailability(
        UpdateListingAvailabilityRequest $request,
        Listing $listing,
    ): JsonResponse {
        $listing = $this->service->updateAvailability(
            $listing,
            $request->validated('availability_status'),
        )->load(['image', 'images'])->loadCount(['favorites', 'visits']);

        return response()->json([
            'success' => true,
            'message' => 'Disponibilité mise à jour avec succès.',
            'data' => new ListingResource($listing),
        ]);
    }

    public function publish(Request $request, Listing $listing): JsonResponse
    {
        Gate::authorize('update', $listing);
        $listing = $this->service->publish($listing)
            ->load(['image', 'images'])
            ->loadCount(['favorites', 'visits']);

        return response()->json([
            'success' => true,
            'message' => 'Annonce publiée avec succès.',
            'data' => new ListingResource($listing),
        ]);
    }

    public function unpublish(Request $request, Listing $listing): JsonResponse
    {
        Gate::authorize('update', $listing);
        $listing = $this->service->unpublish($listing)
            ->load(['image', 'images'])
            ->loadCount(['favorites', 'visits']);

        return response()->json([
            'success' => true,
            'message' => 'Annonce remise en brouillon.',
            'data' => new ListingResource($listing),
        ]);
    }

    public function destroy(Request $request, Listing $listing): JsonResponse
    {
        Gate::authorize('delete', $listing);
        $listing->delete();

        return response()->json([
            'success' => true,
            'message' => 'Annonce archivée avec succès.',
            'data' => null,
        ]);
    }

    public function restore(Request $request, Listing $listing): JsonResponse
    {
        Gate::authorize('restore', $listing);
        abort_unless($listing->trashed(), Response::HTTP_NOT_FOUND);
        $listing->restore();

        return response()->json([
            'success' => true,
            'message' => 'Annonce restaurée.',
            'data' => new ListingResource($listing->fresh()
                ->load(['image', 'images'])
                ->loadCount(['favorites', 'visits'])),
        ]);
    }

    public function uploadPhoto(UploadListingPhotoRequest $request, Listing $listing): JsonResponse
    {
        $image = $this->service->replacePhoto($listing, $request->file('photo'));

        return response()->json([
            'success' => true,
            'message' => 'Photo enregistrée avec succès.',
            'data' => [
                'id' => $image->id,
                'url' => $image->url,
                'mime_type' => $image->mime_type,
                'position' => $image->position,
            ],
        ], Response::HTTP_CREATED);
    }

    public function addPhoto(UploadListingPhotoRequest $request, Listing $listing): JsonResponse
    {
        $this->service->addPhoto($listing, $request->file('photo'));
        $listing = $listing->fresh()
            ->load(['image', 'images'])
            ->loadCount(['favorites', 'visits']);

        return response()->json([
            'success' => true,
            'message' => 'Photo ajoutée avec succès.',
            'data' => new ListingResource($listing),
        ], Response::HTTP_CREATED);
    }

    public function deleteListingPhoto(Request $request, Listing $listing, int $image): JsonResponse
    {
        Gate::authorize('update', $listing);
        $photo = $listing->images()->findOrFail($image);
        $this->service->deleteListingPhoto($listing, $photo);
        $listing = $listing->fresh()
            ->load(['image', 'images'])
            ->loadCount(['favorites', 'visits']);

        return response()->json([
            'success' => true,
            'message' => 'Photo supprimée avec succès.',
            'data' => new ListingResource($listing),
        ]);
    }

    public function reorderPhotos(Request $request, Listing $listing): JsonResponse
    {
        Gate::authorize('update', $listing);
        $data = $request->validate([
            'photo_ids' => ['required', 'array', 'min:1', 'max:8'],
            'photo_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $this->service->reorderPhotos($listing, $data['photo_ids']);

        return response()->json([
            'success' => true,
            'message' => 'Ordre des photos mis à jour.',
            'data' => new ListingResource($listing->fresh()
                ->load(['image', 'images'])
                ->loadCount(['favorites', 'visits'])),
        ]);
    }

    public function deletePhoto(Request $request, Listing $listing): JsonResponse
    {
        Gate::authorize('update', $listing);
        $this->service->deletePhoto($listing);

        return response()->json([
            'success' => true,
            'message' => 'Photo supprimée avec succès.',
            'data' => null,
        ]);
    }
}
