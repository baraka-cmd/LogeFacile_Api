<?php

namespace App\Http\Controllers\Api\Banner;

use App\Http\Controllers\Controller;
use App\Models\Marketing\Banner;
use App\Services\Media\MediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class BannerController extends Controller
{
    public function __construct(private readonly MediaStorageService $media) {} 

    private const INTERNAL_ROUTES = [
        'owner_registration',
        'owner_dashboard',
        'listings',
        'safety_guidelines',
    ];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'position' => ['nullable', 'string', Rule::in([
                'home', 'home_top', 'home_middle', 'home_bottom',
            ])],
            'audience' => ['nullable', 'string', Rule::in(['all', 'tenant', 'owner'])],
            'target_type' => ['nullable', 'string', Rule::in([
                'none', 'internal_route', 'external_url',
            ])],
        ]);

        $query = Banner::query()->visible()->ordered();
        if (! empty($filters['audience'])) {
            $query->whereIn('audience', ['all', $filters['audience']]);
        }
        if (! empty($filters['position'])) {
            $position = $filters['position'] === 'home'
                ? ['home_top', 'home_middle', 'home_bottom']
                : [$filters['position']];
            $query->whereIn('position', $position);
        }
        if (! empty($filters['target_type'])) {
            $query->where('target_type', $filters['target_type']);
        }

        $banners = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Bannières récupérées avec succès',
            'data' => $banners->map(fn (Banner $banner) => $this->publicResource($banner)),
            'total' => $banners->count(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $banner = Banner::query()->visible()->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Bannière récupérée',
            'data' => $this->publicResource($banner),
        ]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'position' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'sort_by' => ['nullable', 'string', Rule::in(['sort_order', 'created_at', 'title'])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
        ]);

        $query = Banner::query();
        if (! empty($filters['position'])) {
            $query->where('position', $filters['position']);
        }

        $banners = $query
            ->orderBy(
                $filters['sort_by'] ?? 'sort_order',
                $filters['sort_direction'] ?? 'asc',
            )
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Bannières administratives récupérées.',
            'data' => $banners->getCollection()->map(fn (Banner $banner) => $this->adminResource($banner)),
            'pagination' => [
                'total' => $banners->total(),
                'count' => $banners->count(),
                'per_page' => $banners->perPage(),
                'current_page' => $banners->currentPage(),
                'last_page' => $banners->lastPage(),
                'has_more' => $banners->hasMorePages(),
            ],
        ]);
    }

    public function adminShow(Banner $banner): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Bannière récupérée.',
            'data' => $this->adminResource($banner),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateBanner($request);
        $this->validateDestination($validated);

        // Les fichiers sont envoyés avant l'écriture SQL. Si TiDB refuse
        // l'insertion, supprimer les fichiers déjà déposés pour éviter les orphelins.
        $storedMedia = [];

        try {
            foreach (['image', 'image_mobile', 'thumbnail'] as $field) {
                $storedMedia[$field] = $this->storeImage($request, $field);
            }

            $banner = Banner::create([
                ...$validated,
                'image' => $storedMedia['image'],
                'image_mobile' => $storedMedia['image_mobile'],
                'thumbnail' => $storedMedia['thumbnail'],
                'created_by' => $request->user()->id,
            ]);
        } catch (Throwable $exception) {
            foreach ($storedMedia as $path) {
                if ($path) {
                    $this->media->delete($path);
                }
            }

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Bannière créée avec succès',
            'data' => $this->adminResource($banner),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $banner = Banner::withTrashed()->findOrFail($id);
        $validated = $this->validateBanner($request, true);
        $this->validateDestination(array_merge(
            $banner->only(['target_type', 'target_key', 'external_url', 'audience']),
            $validated,
        ));

        $replacedMedia = [];
        $newMedia = [];

        try {
            foreach (['image', 'image_mobile', 'thumbnail'] as $field) {
                if (! $request->hasFile($field)) {
                    continue;
                }

                $replacedMedia[$field] = $banner->{$field};
                $newMedia[$field] = $this->storeImage($request, $field);
                $validated[$field] = $newMedia[$field];
            }

            $banner->update($validated);
        } catch (Throwable $exception) {
            // Préserver les anciennes images si le dépôt ou l'écriture SQL échoue.
            foreach ($newMedia as $path) {
                if ($path) {
                    $this->media->delete($path);
                }
            }

            throw $exception;
        }

        // Ne supprimer les anciennes images qu'après confirmation de l'écriture SQL.
        foreach ($replacedMedia as $oldPath) {
            if ($oldPath) {
                $this->media->delete($oldPath);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Bannière mise à jour',
            'data' => $this->adminResource($banner->fresh()),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $banner = Banner::findOrFail($id);
        $banner->delete();

        return response()->json([
            'success' => true,
            'message' => 'Bannière supprimée',
        ]);
    }

    private function validateBanner(Request $request, bool $updating = false): array
    {
        // Les formulaires multipart Flutter sérialisent les booléens en texte.
        // Normaliser explicitement ces deux champs avant la validation Laravel.
        foreach (['is_active', 'is_animated'] as $field) {
            if (! $request->exists($field)) {
                continue;
            }

            $value = $request->input($field);
            if (is_bool($value)) {
                continue;
            }

            if ($value === 'true' || $value === '1' || $value === 1) {
                $request->merge([$field => true]);
            } elseif ($value === 'false' || $value === '0' || $value === 0) {
                $request->merge([$field => false]);
            }
        }

        $required = $updating ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => [$updating ? 'nullable' : 'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'image_mobile' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'thumbnail' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
            'target_type' => [$required, 'string', Rule::in(['none', 'internal_route', 'external_url'])],
            'target_key' => ['nullable', 'string', 'max:100', Rule::in(self::INTERNAL_ROUTES)],
            'target_id' => ['prohibited'],
            'external_url' => ['nullable', 'string', 'max:2048'],
            'audience' => ['sometimes', 'required', 'string', Rule::in(['all', 'tenant', 'owner'])],
            'position' => [$required, 'string', Rule::in([
                'home', 'home_top', 'home_middle', 'home_bottom',
            ])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_active' => ['sometimes', 'boolean'],
            'is_animated' => ['sometimes', 'boolean'],
        ]);
    }

    private function validateDestination(array $validated): void
    {
        $type = $validated['target_type'] ?? null;
        if ($type === 'internal_route') {
            $key = $validated['target_key'] ?? null;
            if (! in_array($key, self::INTERNAL_ROUTES, true)) {
                throw ValidationException::withMessages([
                    'target_key' => 'Cette destination interne n’est pas autorisée.',
                ]);
            }
            if ($key === 'owner_dashboard' && ($validated['audience'] ?? null) !== 'owner') {
                throw ValidationException::withMessages([
                    'audience' => 'Le tableau de bord propriétaire doit cibler les propriétaires.',
                ]);
            }
            if ($key === 'owner_registration' && ($validated['audience'] ?? null) === 'owner') {
                throw ValidationException::withMessages([
                    'audience' => 'Une invitation à devenir propriétaire ne doit pas cibler les propriétaires déjà inscrits.',
                ]);
            }
        }
        if ($type === 'external_url') {
            $url = trim((string) ($validated['external_url'] ?? ''));
            $parts = parse_url($url);
            if (
                filter_var($url, FILTER_VALIDATE_URL) === false
                || ! is_array($parts)
                || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
                || empty($parts['host'])
                || isset($parts['user'])
                || isset($parts['pass'])
            ) {
                throw ValidationException::withMessages([
                    'external_url' => 'La bannière doit utiliser une URL HTTPS valide.',
                ]);
            }
        }
    }

    private function storeImage(Request $request, string $field): ?string
    {
        if (! $request->hasFile($field)) {
            return null;
        }

        return $this->media->store($request->file($field), 'banners/'.$field);
    }

    private function publicResource(Banner $banner): array
    {
        return [
            'id' => $banner->id,
            'title' => $banner->title,
            'subtitle' => $banner->subtitle,
            'description' => $banner->description,
            'image_url' => $this->media->url($banner->image) ?? $banner->image_url,
            'image_mobile_url' => $this->media->url($banner->image_mobile) ?? $banner->mobile_image_url,
            'thumbnail_url' => $this->media->url($banner->thumbnail),
            // Backward-compatible aliases consumed by older Flutter builds.
            'image' => $this->media->url($banner->image) ?? $banner->image_url,
            'image_mobile' => $this->media->url($banner->image_mobile) ?? $banner->mobile_image_url,
            'thumbnail' => $this->media->url($banner->thumbnail),
            'alt_text' => $banner->alt_text,
            'target' => [
                'type' => $banner->target_type,
                'key' => $banner->target_key,
                'external_url' => $banner->target_type === 'external_url'
                    ? $banner->external_url
                    : null,
            ],
            'position' => $banner->position,
            'audience' => $banner->audience ?? 'all',
            'sort_order' => $banner->sort_order,
        ];
    }

    private function adminResource(Banner $banner): array
    {
        return [
            ...$this->publicResource($banner),
            'is_active' => $banner->is_active,
            'is_animated' => $banner->is_animated,
            'start_date' => $banner->start_date?->toDateString(),
            'end_date' => $banner->end_date?->toDateString(),
            'created_by' => $banner->created_by,
            'created_at' => $banner->created_at?->toISOString(),
            'updated_at' => $banner->updated_at?->toISOString(),
        ];
    }
}
