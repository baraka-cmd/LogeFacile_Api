<?php

namespace App\Services\Content;

use App\Models\Admin\AdminLog;
use App\Models\Legal\LegalDocument;
use Illuminate\Support\Facades\DB;

class LegalDocumentPublicationService
{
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

            $scheduled->update([
                'status' => 'published',
                'is_active' => true,
            ]);

            $previousVersion = $lockedDocument->version;
            $lockedDocument->update([
                'title' => $scheduled->title,
                'slug' => $scheduled->slug,
                'type' => $scheduled->type,
                'requires_acceptance' => (bool) $scheduled->requires_acceptance,
                'content' => $scheduled->content,
                'version' => $scheduled->version,
                'published_at' => $scheduled->published_at,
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
                    'effective_at' => $scheduled->effective_at?->toIso8601String(),
                ],
                'method' => 'SYSTEM',
                'is_successful' => true,
            ]);

            return $lockedDocument->fresh()->load('versions');
        });
    }
}
