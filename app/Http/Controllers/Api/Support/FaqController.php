<?php

namespace App\Http\Controllers\Api\Support;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Support\FaqResource;
use App\Models\Support\Faq;
use App\Services\FaqAudienceResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FaqController extends Controller
{
    public function index(Request $request, FaqAudienceResolver $audienceResolver): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:faq_categories,id'],
            'category' => ['nullable', 'string', 'max:180'],
            'popular' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $user = Auth::guard('sanctum')->user();
        $query = Faq::active()
            ->with('faqCategory')
            ->whereHas('faqCategory', fn ($category) => $category->where('is_active', true))
            ->whereIn('audience', $audienceResolver->forUser($user))
            ->ordered();
        if ($user) {
            $query->withExists([
                'helpfulVotes as has_voted' => fn ($votes) => $votes
                    ->where('user_id', $user->id),
            ]);
        }

        if (! empty($data['category_id'])) {
            $query->where('faq_category_id', $data['category_id']);
        }
        if (! empty($data['category'])) {
            $query->whereHas('faqCategory', fn ($category) => $category
                ->where('slug', $data['category']));
        }
        if ($request->boolean('popular')) {
            $query->popular();
        }
        if (! empty($data['search'])) {
            $search = $data['search'];
            $query->where(fn ($builder) => $builder
                ->where('question', 'LIKE', "%{$search}%")
                ->orWhere('answer', 'LIKE', "%{$search}%"));
        }

        $faqs = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'FAQs récupérées avec succès',
            'data' => FaqResource::collection($faqs),
            'total' => $faqs->count(),
        ]);
    }

    public function show(Request $request, int $id, FaqAudienceResolver $audienceResolver): JsonResponse
    {
        $user = Auth::guard('sanctum')->user();
        $query = Faq::active()
            ->with('faqCategory')
            ->whereHas('faqCategory', fn ($category) => $category->where('is_active', true))
            ->whereIn('audience', $audienceResolver->forUser($user));
        if ($user) {
            $query->withExists([
                'helpfulVotes as has_voted' => fn ($votes) => $votes
                    ->where('user_id', $user->id),
            ]);
        }
        $faq = $query->findOrFail($id);
        $faq->incrementViews();
        $faq = $faq->fresh()->load('faqCategory');
        $faq->setAttribute(
            'has_voted',
            $user
                ? $faq->helpfulVotes()->where('user_id', $user->id)->exists()
                : false,
        );

        return response()->json([
            'success' => true,
            'message' => 'FAQ récupérée avec succès',
            'data' => new FaqResource($faq),
        ]);
    }

    public function markHelpful(
        Request $request,
        int $id,
        FaqAudienceResolver $audienceResolver,
    ): JsonResponse {
        $user = Auth::guard('sanctum')->user();
        abort_unless($user, 401);
        $faq = Faq::active()
            ->whereHas('faqCategory', fn ($category) => $category->where('is_active', true))
            ->whereIn('audience', $audienceResolver->forUser($user))
            ->findOrFail($id);

        $created = DB::table('faq_helpful_votes')->insertOrIgnore([
            'faq_id' => $faq->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($created === 1) {
            $faq->incrementHelpful();
        }

        return response()->json([
            'success' => true,
            'message' => 'Merci pour votre retour !',
            'data' => [
                'helpful_count' => (int) $faq->fresh()->helpful_count,
                'already_voted' => $created === 0,
            ],
        ]);
    }
}
