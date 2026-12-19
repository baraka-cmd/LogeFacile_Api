<?php

namespace App\\Http\\Controllers\\Api\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\Api\\Admin\\AdminDashboardRequest;
use App\\Http\\Resources\\Api\\Admin\\AdminDashboardResource;
use App\\Services\\AdminDashboardService;
use Illuminate\\Http\\JsonResponse;

class AdminDashboardController extends Controller
{
    public function __construct(private readonly AdminDashboardService $service)
    {
    }

    public function index(AdminDashboardRequest $request): JsonResponse
    {
        $data = $this->service->dashboard(
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Tableau de bord administrateur récupéré.',
            'data' => new AdminDashboardResource($data),
        ]);
    }
}
