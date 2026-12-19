<?php

namespace App\Http\Controllers\Api\Banner;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\Marketing\Banner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class BannerController extends Controller
{
    private const MAX_PUBLIC_BANNERS_PER_POSITION = 5;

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
            'target_type' => ['nullable', 'string', Rule::in([
                'none', 'internal_route', 'external_url',
            ])],
        ]);

        $query = Banner::query()->visible()->ordered()
            // Exclure les anciennes cibles et positions commerciales jusqu'à leur
            // conversion explicite par un administrateur LogeFacile.
            ->whereIn('position', ['home_top', 'home_middle', 'home_bottom'])
            ->whereIn('target_type', ['none', 'internal_route', 'external_url']);
        $query->whereIn('audience', $this->allowedAudiences());
        if (! empty($filters['position'])) {
            $position = $filters['position'] === 'home'
                ? ['home_top', 'home_middle', 'home_bottom']
                : [$filters['position']];
            $query->whereIn('position', $position);
        }
        if (! empty($filters['target_type'])) {
            $query->where('target_type', $filters['target_type']);
        }

        $banners = $query->get()
            ->groupBy('position')
            ->flatMap(fn ($items) => $items->take(self::MAX_PUBLIC_BANNERS_PER_POSITION))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Bannières récupérées avec succès',
            'data' => $banners->map(fn (Banner $banner) => $this->publicResource($banner)),
            'total' => $banners->count(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $banner = Banner::query()->visible()
            ->whereIn('audience', $this->allowedAudiences())
            ->whereIn('position', ['home_top', 'home_middle', 'home_bottom'])
            ->whereIn('target_type', ['none', 'internal_route', 'external_url'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Bannière récupérée',
            'data' => $this->publicResource($banner),
        ]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'position' => ['nullable', 'string', Rule::in(['home_top', 'home_middle', 'home_bottom'])],
            'audience' => ['nullable', 'string', Rule::in(['all', 'tenant', 'owner'])],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'scheduled', 'expired'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'sort_by' => ['nullable', 'string', Rule::in(['sort_order', 'created_at', 'title'])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
        ]);

        $query = Banner::query();
        if (! empty($filters['position'])) {
            $query->where('position', $filters['position']);
        }
        if (! empty($filters['audience'])) {
            $query->where('audience', $filters['audience']);
        }
        $today = today();
        if (($filters['status'] ?? null) === 'active') {
            $query->where('is_active', true)
                ->where(fn ($dates) => $dates
                    ->whereNull('start_date')
                    ->orWhereDate('start_date', '<=', $today))
                ->where(fn ($dates) => $dates
                    ->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $today));
        } elseif (($filters['status'] ?? null) === 'inactive') {
            $query->where('is_active', false);
        } elseif (($filters['status'] ?? null) === 'scheduled') {
            $query->where('is_active', true)
                ->whereDate('start_date', '>', $today);
        } elseif (($filters['status'] ?? null) === 'expired') {
            $query->where('is_active', true)
                ->whereNotNull('end_date')
                ->whereDate('end_date', '<', $today);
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

        $image = $this->storeImage($request, 'image');
        $imageMobile = $this->storeImage($request, 'image_mobile');
        $thumbnail = $this->storeImage($request, 'thumbnail');

        try {
            $banner = DB::transaction(function () use ($validated, $image, $imageMobile, $thumbnail, $request) {
                $banner = Banner::create([
                    ...$validated,
                    'image' => $image,
                    'image_mobile' => $imageMobile,
                    'thumbnail' => $thumbnail,
                    'created_by' => $request->user()->id,
                ]);
                $this->logChange($request, 'create_banner', $banner, null, [
                    'title' => $banner->title,
                    'audience' => $banner->audience,
                    'position' => $banner->position,
                    'is_active' => (bool) $banner->is_active,
                    'alt_text' => $banner->alt_text,
                ]);
                return $banner;
            });
        } catch (Throwable $exception) {
            foreach ([$image, $imageMobile, $thumbnail] as $storedPath) {
                if ($storedPath) Storage::disk('public')->delete($storedPath);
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

        $replacedPaths = [];
        $newPaths = [];
        foreach (['image', 'image_mobile', 'thumbnail'] as $field) {
            if ($request->hasFile($field)) {
                $oldPath = $banner->{$field};
                $validated[$field] = $this->storeImage($request, $field);
                if ($validated[$field]) $newPaths[] = $validated[$field];
                if ($oldPath) $replacedPaths[] = $oldPath;
            }
        }

        $old = $banner->only(['title', 'audience', 'position', 'sort_order', 'start_date', 'end_date', 'is_active', 'alt_text', 'image', 'image_mobile', 'thumbnail']);
        try {
            DB::transaction(function () use ($banner, $validated, $request, $old) {
            $banner->update($validated);
            $this->logChange($request, 'update_banner', $banner, $old, [
                'title' => $banner->title,
                'audience' => $banner->audience,
                'position' => $banner->position,
                'sort_order' => $banner->sort_order,
                'start_date' => $banner->start_date?->toDateString(),
                'end_date' => $banner->end_date?->toDateString(),
                'is_active' => (bool) $banner->is_active,
                'alt_text' => $banner->alt_text,
                'media_replaced' => array_keys(array_filter($validated, fn ($value, $key) => in_array($key, ['image', 'image_mobile', 'thumbnail'], true), ARRAY_FILTER_USE_BOTH)),
            ]);
            });
        } catch (Throwable $exception) {
            foreach ($newPaths as $newPath) Storage::disk('public')->delete($newPath);
            throw $exception;
        }
        foreach ($replacedPaths as $oldPath) Storage::disk('public')->delete($oldPath);

        return response()->json([
            'success' => true,
            'message' => 'Bannière mise à jour',
            'data' => $this->adminResource($banner->fresh()),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $banner = Banner::findOrFail($id);
        DB::transaction(function () use ($banner, $request) {
            $this->logChange($request, 'archive_banner', $banner, [
                'title' => $banner->title,
                'is_active' => (bool) $banner->is_active,
            ], null);
            $banner->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Bannière supprimée',
        ]);
    }

    private function validateBanner(Request $request, bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'alt_text' => [Rule::requiredIf(!$updating || $request->hasFile('image')), 'nullable', 'string', 'min:3', 'max:255'],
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

        return $request->file($field)->store('banners/'.$field, 'public');
    }

    /** @return list<string> */
    private function allowedAudiences(): array
    {
        $user = Auth::guard('sanctum')->user();
        if (!$user || !$user->canAccessApplication()) {
            return ['all'];
        }
        if ($user->isOwner() || $user->isSeller()) {
            return ['all', 'owner'];
        }
        if ($user->isTenant()) {
            return ['all', 'tenant'];
        }
        return ['all'];
    }

    private function logChange(Request $request, string $action, Banner $banner, ?array $old, ?array $new): void
    {
        AdminLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'module' => 'banners',
            'description' => 'Modification d’une bannière LogeFacile.',
            'target_type' => Banner::class,
            'target_id' => (string) $banner->id,
            'old_data' => $old,
            'new_data' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'is_successful' => true,
        ]);
    }

    private function publicResource(Banner $banner): array
    {
        return [
            'id' => $banner->id,
            'title' => $banner->title,
            'subtitle' => $banner->subtitle,
            'description' => $banner->description,
            'alt_text' => $banner->alt_text,
            'image_url' => $banner->image ? asset('storage/'.$banner->image) : null,
            'image_mobile_url' => $banner->image_mobile ? asset('storage/'.$banner->image_mobile) : null,
            'thumbnail_url' => $banner->thumbnail ? asset('storage/'.$banner->thumbnail) : null,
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
