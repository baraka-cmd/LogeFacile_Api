<?php

namespace App\Console\Commands;

use App\Models\Visit;
use App\Services\VisitService;
use Illuminate\Console\Command;

class ExpirePendingVisits extends Command
{
    protected $signature = 'visits:expire-pending';

    protected $description = 'Expire overdue pending visit requests when a response SLA is configured';

    public function handle(VisitService $visits): int
    {
        $responseHours = config('visits.pending_response_hours');

        if (! is_int($responseHours) || $responseHours < 1) {
            $this->warn('Expiration disabled: configure VISITS_PENDING_RESPONSE_HOURS first.');

            return self::SUCCESS;
        }

        $expired = 0;
        Visit::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subHours($responseHours))
            ->orderBy('id')
            ->chunkById(100, function ($candidates) use ($visits, &$expired) {
                foreach ($candidates as $candidate) {
                    if ($visits->expireIfOverdue($candidate, (int) config('visits.pending_response_hours'))) {
                        $expired++;
                    }
                }
            });

        $this->info("Expired {$expired} pending visit request(s).");

        return self::SUCCESS;
    }
}
