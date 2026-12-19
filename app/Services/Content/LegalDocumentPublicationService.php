<?php

namespace App\Services\Content;

use App\Models\Admin\AdminLog;
use App\Models\Legal\LegalDocument;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LegalDocumentPublicationService
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {
    }

    /**
     * Promote the one due scheduled version atomically.
     *
     * @return LegalDocument The current logical document after promotion.
     */
    public function activateDueVersion(LegalDocument $document): LegalDocument
    {
        return DB::transaction(function () use ($document) {
            $lockedDocument = LegalDocument::query()
                ->lockForUpdate()
                ->findOrFail($document->id);

            $scheduled = $lockedDocument->versions()
                ->where('status', 'scheduled')
                ->whereNotNull('effective_at')
                ->where('effective_at', '<=', now())
                ->orderByDesc('effective_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (!$scheduled) {
                return $lockedDocument->loadMissing('versions');
            }

            $lockedDocument->versions()
                ->where('status', 'published')
                ->update(['status' => 'archived', 'is_active' => false]);

            $publishedAt = now()->utc();
            $scheduled->update([
                'status' => 'published',
                'published_at' => $publishedAt,
                'is_active' => true,
            ]);

            $previousVersion = $lockedDocument->version;
            $lockedDocument->update([
                'title' => $scheduled->title,
                'slug' => $scheduled->slug,
                'type' => $scheduled->type,
                'content' => $scheduled->content,
                'version' => $scheduled->version,
                'published_at' => $publishedAt,
                'effective_at' => $scheduled->effective_at,
                'is_active' => true,
                'status' => 'published',
            ]);

            // Le journal administratif exige un acteur utilisateur : on rattache
            // l'événement système au réviseur qui a approuvé la version planifiée.
            AdminLog::create([
                'user_id' => $scheduled->reviewed_by ?? $scheduled->changed_by,
                'action' => 'activate_scheduled_legal_document',
                'module' => 'legal',
                'description' => 'Activation automatique d’une version légale planifiée et préalablement approuvée.',
                'target_type' => LegalDocument::class,
                'target_id' => (string) $lockedDocument->id,
                'old_data' => ['version' => $previousVersion, 'status' => 'published'],
                'new_data' => [
                    'version' => $scheduled->version,
                    'status' => 'published',
                    'published_at' => $publishedAt->toIso8601String(),
                    'effective_at' => $scheduled->effective_at?->toIso8601String(),
                ],
                'method' => 'SYSTEM',
                'is_successful' => true,
            ]);

            DB::afterCommit(function () use ($lockedDocument): void {
                try {
                    $this->notificationService->notifyLegalDocumentPublished($lockedDocument->fresh());
                } catch (\Throwable $exception) {
                    Log::warning('Legal document publication notification failed.', [
                        'legal_document_id' => $lockedDocument->id,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            });

            return $lockedDocument->fresh()->load('versions');
        });
    }
}
