<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Services\Profile\ProfileSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileSummaryController extends Controller
{
    public function __invoke(
        Request $request,
        ProfileSummaryService $summaryService,
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'data' => $summaryService->summarize($request->user()),
        ]);
    }
}
