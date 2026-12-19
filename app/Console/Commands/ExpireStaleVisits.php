<?php

namespace App\Console\Commands;

use App\Models\Visit;
use App\Services\VisitService;
use Illuminate\Console\Command;

class ExpireStaleVisits extends Command
{
    protected $signature = 'visits:expire';

    protected $description = 'Expire stale visit requests and resolve unanswered reschedule proposals';

    public function handle(VisitService $visits): int
    {
        $ownerCutoff = now()->subHours(
            (int) config('visits.expiration.owner_response_hours', 48),
        );
        $proposalCutoff = now()->subHours(
            (int) config('visits.expiration.proposal_response_hours', 24),
        );

        $processed = 0;

        Visit::query()
            ->where(function ($query) use ($ownerCutoff, $proposalCutoff) {
                $query->where(function ($pending) use ($ownerCutoff) {
                    $pending->where('status', 'pending')
                        ->where(function ($expiry) use ($ownerCutoff) {
                            $expiry->where(function ($configured) {
                                $configured->whereNotNull('expires_at')
                                    ->where('expires_at', '<=', now());
                            })->orWhere(function ($legacy) use ($ownerCutoff) {
                                $legacy->whereNull('expires_at')
                                    ->where('created_at', '<=', $ownerCutoff);
                            });
                        });
                })->orWhere(function ($awaiting) use ($proposalCutoff) {
                    $awaiting->whereIn('status', [
                        'awaiting_tenant_confirmation',
                        'reschedule_pending',
                    ])->where('updated_at', '<=', $proposalCutoff);
                });
            })
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($batch) use ($visits, &$processed) {
                foreach ($batch as $candidate) {
                    if ($visits->expireIfStale($candidate)) {
                        $processed++;
                    }
                }
            });

        $this->info("Processed {$processed} expired visit request(s) or proposals.");

        return self::SUCCESS;
    }
}
