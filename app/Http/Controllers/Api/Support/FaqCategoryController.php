<?php

namespace App\Http\Controllers\Api\Support;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Support\FaqCategoryResource;
use App\Models\Support\FaqCategory;
use App\Services\FaqAudienceResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FaqCategoryController extends Controller
{
    /**
     * Afficher la liste des catégories de FAQ.
     */
    public function index(Request $request, FaqAudienceResolver $audienceResolver): JsonResponse
    {
        $audiences = $audienceResolver->forUser(Auth::guard('sanctum')->user());
        $categories = FaqCategory::active()
            ->ordered()
            ->whereHas('faqs', function ($query) use ($audiences) {
                $query->where('is_active', true)
                    ->whereIn('audience', $audiences);
            })
            ->withCount(['faqs' => function ($query) use ($audiences) {
                $query->where('is_active', true)->whereIn('audience', $audiences);
            }])
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Catégories de FAQ récupérées avec succès',
            'data' => FaqCategoryResource::collection($categories),
        ]);
    }

    /**
     * Afficher une catégorie spécifique.
     */
    public function show(Request $request, int $id, FaqAudienceResolver $audienceResolver): JsonResponse
    {
        $audiences = $audienceResolver->forUser(Auth::guard('sanctum')->user());
        $category = FaqCategory::active()
            ->whereHas('faqs', function ($query) use ($audiences) {
                $query->where('is_active', true)
                    ->whereIn('audience', $audiences);
            })
            ->with(['faqs' => function ($query) use ($audiences) {
                $query->active()
                    ->whereIn('audience', $audiences)
                    ->ordered();
            }])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Catégorie récupérée avec succès',
            'data' => new FaqCategoryResource($category),
        ]);
    }
}
