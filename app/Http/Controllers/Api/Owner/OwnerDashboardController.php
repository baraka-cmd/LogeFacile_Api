<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Owner\OwnerDashboardResource;
use App\Models\Listing;
use App\Services\OwnerDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OwnerDashboardController extends Controller
{
    public function __construct(private readonly OwnerDashboardService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Listing::class);

        return response()->json([
            'success' => true,
            'message' => 'Tableau de bord récupéré.',
            'data' => new OwnerDashboardResource(
                $this->service->dashboard($request->user()),
            ),
        ]);
    }

    public function dismissOnboarding(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;

        if (! $profile) {
            $profile = $request->user()->profile()->create([]);
        }

        $profile->update([
            'owner_onboarding_dismissed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Checklist masquée.',
            'data' => ['dismissed' => true],
        ]);
    }

    public function reopenOnboarding(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;

        if (! $profile) {
            $profile = $request->user()->profile()->create([]);
        }

        $profile->update([
            'owner_onboarding_dismissed_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Checklist réouverte.',
            'data' => ['dismissed' => false],
        ]);
    }
}
