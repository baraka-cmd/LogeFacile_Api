<?php

namespace App\Http\Controllers\Api\Legal;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Legal\LegalDocumentResource;
use App\Models\Legal\LegalDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LegalDocumentController extends Controller
{
    public function accept(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'context' => ['nullable', 'string', 'max:80'],
        ]);
        $document = $this->publishedQuery()
            ->whereKey($id)
            ->with('versions')
            ->firstOrFail();
        $document = $this->applyEffectiveVersion($document);

        DB::table('legal_document_acceptances')->insertOrIgnore([
            'user_id' => $request->user()->id,
            'legal_document_id' => $document->id,
            'version' => $document->version,
            'context' => $data['context'] ?? null,
            'accepted_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'document_id' => $document->id,
                'version' => $document->version,
                'accepted_at' => DB::table('legal_document_acceptances')
                    ->where('user_id', $request->user()->id)
                    ->where('legal_document_id', $document->id)
                    ->where('version', $document->version)
                    ->value('accepted_at'),
            ],
        ]);
    }

    /**
     * Afficher un document légal par son slug.
     *
     * @param string $slug
     * @return JsonResponse
     */
    public function show(string $slug): JsonResponse
    {
        try {
            $document = $this->publishedQuery()
                ->where(function ($query) use ($slug) {
                    $query->where('slug', $slug)
                        ->orWhereHas('versions', fn ($versions) => $versions
                            ->where('slug', $slug)
                            ->where('status', 'scheduled')
                            ->where('effective_at', '<=', now()));
                })
                ->with('versions')
                ->first();

            if (!$document) {
                return response()->json([
                    'success' => false,
                    'message' => 'Document introuvable',
                ], 404);
            }
            $document = $this->applyEffectiveVersion($document);

            return response()->json([
                'success' => true,
                'message' => 'Document récupéré avec succès',
                'data' => new LegalDocumentResource($document),
            ], 200);

        } catch (\Exception $e) {
            Log::error('LegalDocumentController::show', ['error' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du document',
            ], 500);
        }
    }

    /**
     * Afficher un document légal par son type.
     *
     * @param string $type
     * @return JsonResponse
     */
    public function showByType(string $type): JsonResponse
    {
        try {
            $document = $this->publishedQuery()
                ->where(function ($query) use ($type) {
                    $query->where('type', $type)
                        ->orWhereHas('versions', fn ($versions) => $versions
                            ->where('type', $type)
                            ->where('status', 'scheduled')
                            ->where('effective_at', '<=', now()));
                })
                ->with('versions')
                ->latest()
                ->first();

            if (!$document) {
                return response()->json([
                    'success' => false,
                    'message' => 'Document introuvable',
                ], 404);
            }
            $document = $this->applyEffectiveVersion($document);

            return response()->json([
                'success' => true,
                'message' => 'Document récupéré avec succès',
                'data' => new LegalDocumentResource($document),
            ], 200);

        } catch (\Exception $e) {
            Log::error('LegalDocumentController::showByType', ['error' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du document',
            ], 500);
        }
    }

    /**
     * Afficher tous les documents légaux actifs.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $documents = $this->publishedQuery()
                ->orderBy('published_at', 'desc')
                ->with('versions')
                ->get();
            $documents->transform(
                fn (LegalDocument $document) => $this->applyEffectiveVersion($document)
            );

            return response()->json([
                'success' => true,
                'message' => 'Documents légaux récupérés avec succès',
                'data' => LegalDocumentResource::collection($documents),
            ], 200);

        } catch (\Exception $e) {
            Log::error('LegalDocumentController::index', ['error' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des documents',
            ], 500);
        }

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

    private function publishedQuery()
    {
        return LegalDocument::query()
            ->whereIn('audience', $this->allowedAudiences())
            ->where(function ($query) {
            $query->where(fn ($current) => $current->active()->published())
                ->orWhereHas('versions', fn ($versions) => $versions
                    ->where('status', 'scheduled')
                    ->where('published_at', '<=', now()));
        });
    }

    private function applyEffectiveVersion(LegalDocument $document): LegalDocument
    {
        $version = $document->versions()
            ->where('status', 'scheduled')
            ->where('effective_at', '<=', now())
            ->orderByDesc('effective_at')
            ->orderByDesc('id')
            ->first();

        if (!$version) {
            return $document;
        }

        $document->setAttribute('title', $version->title);
        $document->setAttribute('slug', $version->slug);
        $document->setAttribute('type', $version->type);
        $document->setAttribute('content', $version->content);
        $document->setAttribute('version', $version->version);
        $document->setAttribute('published_at', $version->published_at);
        $document->setAttribute('effective_at', $version->effective_at);
        $document->setAttribute('is_active', true);
        $document->setAttribute('status', 'published');

        return $document;
    }
}