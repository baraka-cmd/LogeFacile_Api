<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\Support\Faq;
use App\Models\Support\FaqCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminFaqController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', 'exists:faq_categories,id'],
            'audience' => ['nullable', Rule::in(['all', 'tenant', 'owner'])],
            'status' => ['nullable', Rule::in(['published', 'draft'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Faq::query()->with('faqCategory');
        if (isset($filters['category_id'])) {
            $query->where('faq_category_id', $filters['category_id']);
        }
        if (isset($filters['audience'])) {
            $query->where('audience', $filters['audience']);
        }
        if (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'published');
        }
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(fn ($builder) => $builder
                ->where('question', 'like', "%{$search}%")
                ->orWhere('answer', 'like', "%{$search}%"));
        }

        return response()->json([
            'success' => true,
            'data' => $query->ordered()->paginate($filters['per_page'] ?? 25),
        ]);
    }

    public function show(int $id)
    {
        return response()->json([
            'success' => true,
            'data' => $this->faqPayload(Faq::with('faqCategory')->findOrFail($id)),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedFaq($request);
        $faq = DB::transaction(function () use ($data, $request) {
            $faq = Faq::create([
                'faq_category_id' => $data['faq_category_id'],
                'question' => trim($data['question']),
                'answer' => $this->sanitize($data['answer']),
                'slug' => Str::slug($data['question']).'-'.Str::lower(Str::random(8)),
                'audience' => $data['audience'],
                'sort_order' => $data['sort_order'] ?? 0,
                'is_popular' => $data['is_popular'] ?? false,
                'is_active' => false,
            ]);
            $this->logChange($request, 'create_faq', $faq, null, [
                'question' => $faq->question,
                'audience' => $faq->audience,
                'status' => 'draft',
            ]);

            return $faq->load('faqCategory');
        });

        return response()->json(['success' => true, 'data' => $this->faqPayload($faq)], 201);
    }

    public function update(Request $request, int $id)
    {
        $faq = Faq::query()->findOrFail($id);
        if ($faq->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Dépubliez cette FAQ avant de modifier son contenu.',
                'code' => 'FAQ_MUST_BE_UNPUBLISHED',
            ], 409);
        }
        $data = $this->validatedFaq($request, $faq);
        $old = [
            'question' => $faq->question,
            'answer_sha256' => hash('sha256', $faq->answer),
            'category_id' => $faq->faq_category_id,
            'audience' => $faq->audience,
            'is_active' => (bool) $faq->is_active,
        ];
        DB::transaction(function () use ($faq, $data, $request, $old) {
            $faq->update([
                'faq_category_id' => $data['faq_category_id'],
                'question' => trim($data['question']),
                'answer' => $this->sanitize($data['answer']),
                'slug' => Str::slug($data['question']).'-'.$faq->id,
                'audience' => $data['audience'],
                'sort_order' => $data['sort_order'] ?? $faq->sort_order,
                'is_popular' => $data['is_popular'] ?? false,
            ]);
            $this->logChange($request, 'update_faq_draft', $faq, $old, [
                'question' => $faq->question,
                'answer_sha256' => hash('sha256', $faq->answer),
                'status' => 'draft',
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => $this->faqPayload($faq->fresh()->load('faqCategory')),
        ]);
    }

    public function publish(Request $request, int $id)
    {
        $faq = Faq::query()->with('faqCategory')->findOrFail($id);
        $category = $faq->faqCategory;
        abort_unless($category?->is_active, 422, 'Activez la catégorie avant de publier cette FAQ.');
        $faq->update(['is_active' => true]);
        $this->logChange($request, 'publish_faq', $faq, ['is_active' => false], [
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->faqPayload($faq->fresh()->load('faqCategory')),
        ]);
    }

    public function unpublish(Request $request, int $id)
    {
        $faq = Faq::query()->findOrFail($id);
        $faq->update(['is_active' => false]);
        $this->logChange($request, 'unpublish_faq', $faq, ['is_active' => true], [
            'is_active' => false,
        ]);

        return response()->json(['success' => true, 'data' => $faq->fresh()]);
    }

    public function destroy(Request $request, int $id)
    {
        $faq = Faq::query()->findOrFail($id);
        $this->logChange($request, 'archive_faq', $faq, [
            'question' => $faq->question,
            'is_active' => (bool) $faq->is_active,
        ], null);
        $faq->delete();

        return response()->json(['success' => true, 'message' => 'FAQ archivée.']);
    }

    public function reorder(Request $request)
    {
        $items = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*.id' => ['required', 'integer', 'distinct', 'exists:faqs,id'],
            'items.*.sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ])['items'];

        DB::transaction(function () use ($items, $request) {
            foreach ($items as $item) {
                $faq = Faq::query()->lockForUpdate()->findOrFail($item['id']);
                $oldOrder = (int) $faq->sort_order;
                $newOrder = (int) $item['sort_order'];
                if ($oldOrder === $newOrder) {
                    continue;
                }
                $faq->update(['sort_order' => $newOrder]);
                $this->logChange($request, 'reorder_faq', $faq, [
                    'sort_order' => $oldOrder,
                ], [
                    'sort_order' => $newOrder,
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Ordre des questions mis à jour.',
        ]);
    }

    public function stats()
    {
        $popular = Faq::query()
            ->where('is_active', true)
            ->orderByDesc('views_count')
            ->limit(10)
            ->get(['id', 'question', 'views_count', 'helpful_count']);

        return response()->json([
            'success' => true,
            'data' => [
                'published_count' => Faq::where('is_active', true)->count(),
                'draft_count' => Faq::where('is_active', false)->count(),
                'views_count' => (int) Faq::sum('views_count'),
                'helpful_count' => (int) Faq::sum('helpful_count'),
                'most_viewed' => $popular,
                'least_helpful' => Faq::query()
                    ->where('is_active', true)
                    ->where('views_count', '>', 0)
                    ->orderBy('helpful_count')
                    ->limit(10)
                    ->get(['id', 'question', 'views_count', 'helpful_count']),
            ],
        ]);
    }

    private function validatedFaq(Request $request, ?Faq $faq = null): array
    {
        $data = $request->validate([
            'faq_category_id' => ['required', 'integer', 'exists:faq_categories,id'],
            'question' => ['required', 'string', 'min:5', 'max:500'],
            'answer' => ['required', 'string', 'min:1', 'max:50000'],
            'audience' => [
                'required',
                Rule::in(['all', 'tenant', 'owner', 'client', 'seller']),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_popular' => ['nullable', 'boolean'],
        ]);
        $category = FaqCategory::query()
            ->whereKey($data['faq_category_id'])
            ->where('is_active', true)
            ->exists();
        abort_unless($category, 422, 'La catégorie sélectionnée est inactive.');

        $data['audience'] = match ($data['audience']) {
            'client' => 'tenant',
            'seller' => 'owner',
            default => $data['audience'],
        };

        return $data;
    }

    private function sanitize(string $content): string
    {
        $content = preg_replace('#<(script|style|iframe|object|svg)[^>]*>.*?</\1>#is', '', $content) ?? '';
        $content = strip_tags($content, '<p><br><ul><ol><li><h2><h3><h4><strong><em><blockquote>');

        return preg_replace(
            '/<(p|br|ul|ol|li|h2|h3|h4|strong|em|blockquote)\b[^>]*>/i',
            '<$1>',
            $content
        ) ?? '';
    }

    private function faqPayload(Faq $faq): array
    {
        $payload = $faq->toArray();
        $payload['category'] = $faq->faqCategory?->only(['id', 'name', 'slug']);
        unset($payload['faq_category']);

        return $payload;
    }

    private function logChange(
        Request $request,
        string $action,
        Faq $faq,
        ?array $old,
        ?array $new
    ): void {
        AdminLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'module' => 'faq',
            'description' => 'Modification d’une FAQ.',
            'target_type' => Faq::class,
            'target_id' => (string) $faq->id,
            'old_data' => $old,
            'new_data' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'is_successful' => true,
        ]);
    }
}
