<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\Legal\LegalDocument;
use App\Models\Legal\LegalDocumentVersion;
use App\Services\Content\LegalDocumentPublicationService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminLegalDocumentController extends Controller
{
    private const TYPES = [
        'terms_conditions',
        'privacy_policy',
        'refund_policy',
        'shipping_policy',
        'listing_rules',
        'visit_rules',
        'review_rules',
        'moderation_policy',
        'owner_verification_policy',
        'about',
        'other',
    ];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(self::TYPES)],
            'status' => ['nullable', Rule::in(['draft', 'in_review', 'approved', 'published', 'scheduled'])],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = LegalDocument::query()->with('versions');

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(fn ($builder) => $builder
                ->where('title', 'like', "%{$search}%")
                ->orWhere('slug', 'like', "%{$search}%"));
        }

        $documents = $query->orderByDesc('updated_at')->paginate($filters['per_page'] ?? 25);
        $documents->getCollection()->transform(fn (LegalDocument $document) => $this->documentPayload($document));

        return response()->json(['success' => true, 'data' => $documents]);
    }

    public function show(int $id)
    {
        $document = LegalDocument::query()->with('versions')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $this->documentPayload($document),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateDocument($request);
        $slug = Str::slug($data['slug'] ?? $data['title']);
        if ($slug === '') {
            return response()->json([
                'success' => false,
                'message' => 'Le titre ou le slug doit contenir au moins une lettre ou un chiffre.',
                'code' => 'INVALID_SLUG',
            ], 422);
        }

        $document = DB::transaction(function () use ($data, $slug, $request) {
            $document = LegalDocument::create([
                'title' => $data['title'],
                'slug' => $slug,
                'type' => $data['type'],
                'audience' => $data['audience'],
                'requires_acceptance' => $data['requires_acceptance'],
                'content' => '',
                'version' => $data['version'],
                'published_at' => null,
                'is_active' => false,
                'status' => 'draft',
            ]);
            $version = $this->createVersion($document, $data, $slug, $request->user()->id);
            $this->logChange($request, 'create_legal_document', $document, null, [
                'version' => $version->version,
                'status' => $version->status,
                'content_sha256' => hash('sha256', $version->content),
            ]);

            return $document->load('versions');
        });

        return response()->json([
            'success' => true,
            'data' => $this->documentPayload($document),
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $document = LegalDocument::query()->findOrFail($id);
        $data = $this->validateDocument($request, $document);
        if ($document->is_active && (
            $data['audience'] !== ($document->audience ?? 'all')
            || $data['requires_acceptance'] !== (bool) $document->requires_acceptance
        )) {
            abort(409, 'L’audience et l’exigence d’acceptation d’un document publié ne peuvent pas être modifiées sans dépublier le document.');
        }
        $versionAlreadyInWorkflow = $document->versions()
            ->where('version', $data['version'])
            ->where('status', '<>', 'draft')
            ->exists();
        if ($versionAlreadyInWorkflow) {
            abort(409, 'Ce numéro de version est déjà engagé dans un workflow de révision ou de publication.');
        }
        $slug = Str::slug($data['slug'] ?? $data['title']);
        if ($slug === '') {
            return response()->json([
                'success' => false,
                'message' => 'Le titre ou le slug doit contenir au moins une lettre ou un chiffre.',
                'code' => 'INVALID_SLUG',
            ], 422);
        }

        $version = DB::transaction(function () use ($request, $document, $data, $slug) {
            if (!$document->is_active) {
                $document->update([
                    'audience' => $data['audience'],
                ]);
            }
            // Seul un brouillon est modifiable. Une version soumise, approuvée,
            // programmée ou publiée conserve son contenu et son historique.
            $draft = $document->versions()
                ->where('status', 'draft')
                ->latest('created_at')
                ->first();

            if (!$draft && $document->is_active && $document->published_at) {
                $this->storePublishedSnapshot($document, $request->user()->id);
            }

            if ($draft) {
                $draft->update([
                    'changed_by' => $request->user()->id,
                    'title' => $data['title'],
                    'slug' => $slug,
                    'type' => $data['type'],
                    'content' => $this->sanitizeContent($data['content']),
                    'version' => $data['version'],
                    'status' => 'draft',
                    'published_at' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_note' => null,
                    'is_active' => false,
                ]);
            } else {
                $draft = $this->createVersion($document, $data, $slug, $request->user()->id);
            }

            $this->logChange($request, 'update_legal_document_draft', $document, [
                'version' => $document->version,
                'status' => $document->status,
            ], [
                'version' => $draft->version,
                'status' => $draft->status,
                'content_sha256' => hash('sha256', $draft->content),
            ]);

            return $draft;
        });

        return response()->json([
            'success' => true,
            'data' => [
                'document' => $this->documentPayload($document->fresh()->load('versions')),
                'draft' => $this->versionPayload($version),
            ],
        ]);
    }

    public function submitForReview(Request $request, int $id)
    {
        $document = LegalDocument::query()->findOrFail($id);
        $draft = $document->versions()
            ->where('status', 'draft')
            ->latest('created_at')
            ->first();
        if (!$draft) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun brouillon ne peut être soumis à validation.',
                'code' => 'LEGAL_DRAFT_NOT_FOUND',
            ], 409);
        }
        DB::transaction(function () use ($draft, $request, $document) {
            $draft->update([
                'status' => 'in_review',
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ]);
            $this->logChange($request, 'submit_legal_document_for_review', $document, [
                'status' => 'draft',
            ], [
                'version' => $draft->version,
                'status' => 'in_review',
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => $this->versionPayload($draft->fresh()),
        ]);
    }

    public function requestChanges(Request $request, int $id)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $document = LegalDocument::query()->findOrFail($id);
        $version = $document->versions()
            ->where('status', 'in_review')
            ->latest('created_at')
            ->first();

        if (!$version) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune version n’est en attente de révision.',
                'code' => 'LEGAL_REVIEW_NOT_FOUND',
            ], 409);
        }

        if ($version->changed_by === $request->user()->id && !$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'L’auteur ne peut pas demander lui-même les corrections.',
                'code' => 'LEGAL_REVIEWER_MUST_DIFFER',
            ], 409);
        }

        DB::transaction(function () use ($request, $document, $version, $data) {
            $version->update([
                'status' => 'draft',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => trim($data['reason']),
            ]);

            $this->logChange($request, 'request_legal_document_changes', $document, [
                'version' => $version->version,
                'status' => 'in_review',
            ], [
                'version' => $version->version,
                'status' => 'draft',
                'review_note' => trim($data['reason']),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Corrections demandées. La version est revenue en brouillon.',
            'data' => $this->versionPayload($version->fresh()),
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $document = LegalDocument::query()->findOrFail($id);
        $draft = $document->versions()
            ->where('status', 'in_review')
            ->latest('created_at')
            ->first();
        if (!$draft) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune version n’est en attente de validation.',
                'code' => 'LEGAL_REVIEW_NOT_FOUND',
            ], 409);
        }
        if ($draft->changed_by === $request->user()->id && !$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Une autre personne doit valider cette version.',
                'code' => 'LEGAL_REVIEWER_MUST_DIFFER',
            ], 409);
        }
        DB::transaction(function () use ($draft, $request, $document) {
            $draft->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            $this->logChange($request, 'approve_legal_document', $document, [
                'version' => $draft->version,
                'status' => 'in_review',
            ], [
                'version' => $draft->version,
                'status' => 'approved',
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => $this->versionPayload($draft->fresh()),
        ]);
    }

    public function publish(Request $request, int $id, LegalDocumentPublicationService $publicationService, NotificationService $notificationService)
    {
        $data = $request->validate([
            'effective_at' => ['nullable', 'date'],
        ]);

        return DB::transaction(function () use ($request, $id, $data, $publicationService, $notificationService) {
            // Le verrou empêche deux publications concurrentes de remplacer
            // simultanément la version officielle du même document.
            $document = LegalDocument::query()->lockForUpdate()->findOrFail($id);
            $document = $publicationService->activateDueVersion($document);
            $draft = $document->versions()
                ->whereIn('status', ['approved', 'scheduled'])
                ->lockForUpdate()
                ->latest('created_at')
                ->first();

            if (!$draft) {
                return response()->json([
                    'success' => false,
                    'message' => 'Seule une version approuvée peut être publiée.',
                    'code' => 'LEGAL_VERSION_NOT_APPROVED',
                ], 409);
            }

            $effectiveAt = isset($data['effective_at'])
                ? Carbon::parse($data['effective_at'])->utc()
                : now()->utc();

            if ($effectiveAt->isFuture()) {
                $document->versions()
                    ->where('status', 'scheduled')
                    ->where('id', '<>', $draft->id)
                    ->update(['status' => 'archived', 'is_active' => false]);

                $draft->update([
                    'status' => 'scheduled',
                    // Une version programmée n'est pas encore publiée.
                    'published_at' => null,
                    'effective_at' => $effectiveAt,
                    'is_active' => false,
                ]);
                $this->logChange($request, 'schedule_legal_document', $document, [
                    'status' => $document->status,
                ], [
                    'version' => $draft->version,
                    'effective_at' => $effectiveAt->toIso8601String(),
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Publication programmée.',
                    'data' => $this->versionPayload($draft->fresh()),
                ], 202);
            }

            $document->versions()
                ->whereIn('status', ['published', 'scheduled'])
                ->where('id', '<>', $draft->id)
                ->update(['status' => 'archived', 'is_active' => false]);

            $draft->update([
                'status' => 'published',
                'published_at' => now(),
                'effective_at' => $effectiveAt,
                'is_active' => true,
            ]);

            $document->update([
                'title' => $draft->title,
                'slug' => $draft->slug,
                'type' => $draft->type,
                    'content' => $draft->content,
                'version' => $draft->version,
                'published_at' => now(),
                'effective_at' => $effectiveAt,
                'is_active' => true,
                'status' => 'published',
            ]);

            $publishedDocument = $document->fresh();
            DB::afterCommit(function () use ($notificationService, $publishedDocument): void {
                try {
                    $notificationService->notifyLegalDocumentPublished($publishedDocument);
                } catch (\Throwable $exception) {
                    Log::warning('Legal document publication notification failed.', [
                        'legal_document_id' => $publishedDocument->id,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            });

            $this->logChange($request, 'publish_legal_document', $document, [
                'status' => 'draft',
            ], [
                'version' => $draft->version,
                'status' => 'published',
                'published_at' => now()->utc()->toIso8601String(),
                'effective_at' => $effectiveAt->toIso8601String(),
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->documentPayload($document->fresh()->load('versions')),
            ]);
        });
    }

    public function unpublish(Request $request, int $id)
    {
        $document = LegalDocument::query()->findOrFail($id);
        $old = ['version' => $document->version, 'status' => $document->status];
        DB::transaction(function () use ($document, $request, $old) {
            $document->update([
                'is_active' => false,
                'status' => 'draft',
                'published_at' => null,
            ]);
            $document->versions()
                ->where('status', 'published')
                ->update(['status' => 'archived']);
            $document->versions()
                ->where('status', 'scheduled')
                ->update(['status' => 'archived', 'is_active' => false]);
            $this->logChange($request, 'unpublish_legal_document', $document, $old, [
                'status' => 'draft',
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Document dépublié.']);
    }

    public function versions(int $id)
    {
        $document = LegalDocument::query()->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $document->versions()
                ->with('changedBy:id,name')
                ->orderByDesc('created_at')
                ->paginate(25)
                ->through(fn (LegalDocumentVersion $version) => $this->versionPayload($version)),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $document = LegalDocument::query()->findOrFail($id);
        if ($document->is_active && $document->published_at) {
            return response()->json([
                'success' => false,
                'message' => 'Dépubliez le document avant de l’archiver.',
                'code' => 'LEGAL_DOCUMENT_PUBLISHED',
            ], 409);
        }

        DB::transaction(function () use ($request, $document) {
            $this->logChange($request, 'archive_legal_document', $document, [
                'status' => $document->status,
            ], null);
            $document->delete();
        });

        return response()->json(['success' => true, 'message' => 'Document archivé.']);
    }

    private function validateDocument(Request $request, ?LegalDocument $document = null): array
    {
        $slugRule = Rule::unique('legal_documents', 'slug');
        if ($document) {
            $slugRule->ignore($document->id);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:250', $slugRule],
            'type' => ['required', Rule::in(self::TYPES)],
            'audience' => ['sometimes', 'required', Rule::in(['all', 'tenant', 'owner'])],
            'requires_acceptance' => ['sometimes', 'boolean'],
            'content' => ['required', 'string', 'min:1', 'max:1000000'],
            'version' => ['required', 'string', 'regex:/^\d+\.\d+(\.\d+)?$/', 'max:20'],
        ]);
        $data['audience'] = $data['audience'] ?? ($document?->audience ?? 'all');
        $data['requires_acceptance'] = (bool) ($data['requires_acceptance'] ?? $document?->requires_acceptance ?? false);
        $data['content'] = $this->sanitizeContent($data['content']);
        if (trim(strip_tags($data['content'])) === '') {
            abort(422, 'Le contenu du document ne peut pas être vide.');
        }

        $publishedVersion = $document?->versions()
            ->whereIn('status', ['published', 'archived'])
            ->orderByDesc('published_at')
            ->value('version');
        if (!$publishedVersion && $document?->versions()->doesntExist()) {
            $publishedVersion = $document->version;
        }
        if ($publishedVersion && version_compare($data['version'], $publishedVersion, '<=')) {
            abort(422, 'Chaque nouvelle version doit avoir un numéro supérieur à la dernière version publiée.');
        }

        $scheduledOrDraftVersion = $document?->versions()
            ->whereIn('status', ['draft', 'in_review', 'approved', 'scheduled'])
            ->latest('created_at')
            ->value('version');
        if ($scheduledOrDraftVersion
            && version_compare($data['version'], $scheduledOrDraftVersion, '<')) {
            abort(422, 'La version du brouillon ne peut pas diminuer.');
        }

        return $data;
    }

    private function sanitizeContent(string $content): string
    {
        $content = preg_replace(
            '#<(script|style|iframe|object|svg)[^>]*>.*?</\1>#is',
            '',
            $content
        ) ?? '';
        $content = strip_tags($content, '<p><br><ul><ol><li><h2><h3><h4><strong><em><blockquote>');

        return preg_replace(
            '/<(p|br|ul|ol|li|h2|h3|h4|strong|em|blockquote)\b[^>]*>/i',
            '<$1>',
            $content
        ) ?? '';
    }

    private function createVersion(
        LegalDocument $document,
        array $data,
        string $slug,
        int $userId
    ): LegalDocumentVersion {
        return $document->versions()->create([
            'changed_by' => $userId,
            'title' => $data['title'],
            'slug' => $slug,
            'type' => $data['type'],
            'content' => $this->sanitizeContent($data['content']),
            'version' => $data['version'],
            'published_at' => null,
            'is_active' => false,
            'status' => 'draft',
            'created_at' => now(),
        ]);
    }

    private function storePublishedSnapshot(LegalDocument $document, int $userId): void
    {
        if ($document->versions()->where('version', $document->version)->exists()) {
            return;
        }

        $document->versions()->create([
            'changed_by' => $userId,
            'title' => $document->title,
            'slug' => $document->slug,
            'type' => $document->type,
            'content' => $document->content,
            'version' => $document->version,
            'published_at' => $document->published_at,
            'effective_at' => $document->effective_at,
            'is_active' => true,
            'status' => 'published',
            'created_at' => $document->updated_at ?? now(),
        ]);
    }

    private function documentPayload(LegalDocument $document): array
    {
        $draft = $document->versions
            ->whereIn('status', ['draft', 'in_review', 'approved', 'scheduled'])
            ->sortByDesc('created_at')
            ->first();

        return [
            'id' => $document->id,
            'title' => $document->title,
            'slug' => $document->slug,
            'type' => $document->type,
            'audience' => $document->audience ?? 'all',
            'requires_acceptance' => (bool) $document->requires_acceptance,
            'content' => $document->content,
            'version' => $document->version,
            'status' => $document->status,
            'is_active' => (bool) $document->is_active,
            'published_at' => $document->published_at?->toIso8601String(),
            'effective_at' => $document->effective_at?->toIso8601String(),
            'draft' => $draft ? $this->versionPayload($draft) : null,
            'updated_at' => $document->updated_at?->toIso8601String(),
        ];
    }

    private function versionPayload(LegalDocumentVersion $version): array
    {
        return [
            'id' => $version->id,
            'title' => $version->title,
            'slug' => $version->slug,
            'type' => $version->type,
            'content' => $version->content,
            'version' => $version->version,
            'status' => $version->status,
            'is_active' => (bool) $version->is_active,
            'published_at' => $version->published_at?->toIso8601String(),
            'effective_at' => $version->effective_at?->toIso8601String(),
            'changed_by' => $version->changedBy?->name,
            'reviewed_by' => $version->reviewedBy?->name,
            'reviewed_at' => $version->reviewed_at?->toIso8601String(),
            'review_note' => $version->review_note,
            'created_at' => $version->created_at?->toIso8601String(),
        ];
    }

    private function logChange(
        Request $request,
        string $action,
        LegalDocument $document,
        ?array $old,
        ?array $new
    ): void {
        AdminLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'module' => 'legal',
            'description' => 'Mise à jour d’un document légal.',
            'target_type' => LegalDocument::class,
            'target_id' => (string) $document->id,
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
