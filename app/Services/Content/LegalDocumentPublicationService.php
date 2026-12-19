<?php

namespace App\Services\Content;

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

            $lockedDocument->update([
                'title' => $scheduled->title,
                'slug' => $scheduled->slug,
                'type' => $scheduled->type,
                'content' => $scheduled->content,
                'version' => $scheduled->version,
                'published_at' => $scheduled->published_at,
                'effective_at' => $scheduled->effective_at,
                'is_active' => true,
                'status' => 'published',
            ]);

            return $lockedDocument->fresh()->load('versions');
        });
    }
}
