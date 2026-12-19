<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Visit\VisitResource;
use App\Models\Visit;
use App\Models\Admin\Setting;
use App\Models\VisitStatusHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminVisitController extends Controller
{
    public function stats(): JsonResponse
    {
        $responseTargetHours = max(1, (int) Setting::get('real_estate.visit_response_target_hours', 24));
        $responseCutoff = now()->subHours($responseTargetHours);

        $counts = Visit::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($count) => (int) $count);

        return response()->json([
            'success' => true,
            'data' => [
                'total' => (int) Visit::query()->count(),
                'by_status' => $counts,
                'absence_reported' => (int) Visit::query()
                    ->whereNotNull('no_show_reported_by')
                    ->count(),
                'response_target_hours' => $responseTargetHours,
                'pending_response_overdue' => (int) Visit::query()
                    ->where('status', 'pending')
                    ->where('created_at', '<=', $responseCutoff)
                    ->count(),
                'upcoming_confirmed' => (int) Visit::query()
                    ->where('status', 'confirmed')
                    ->where('scheduled_at', '>=', now())
                    ->count(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:'.implode(',', Visit::STATUSES)],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'listing_id' => ['nullable', 'integer', 'min:1'],
            'absence_reported' => ['nullable', 'boolean'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Visit::query()->with([
            'listing.image',
            'tenant.profile',
            'owner.profile',
            'proposer.profile',
        ]);

        foreach (['status', 'owner_id', 'tenant_id', 'listing_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['absence_reported'] ?? false) === true) {
            $query->whereNotNull('no_show_reported_by');
        }

        if (! empty($filters['date_from'])) {
            $query->whereRaw(
                'DATE(COALESCE(scheduled_at, proposed_for, requested_for)) >= ?',
                [$filters['date_from']],
            );
        }
        if (! empty($filters['date_to'])) {
            $query->whereRaw(
                'DATE(COALESCE(scheduled_at, proposed_for, requested_for)) <= ?',
                [$filters['date_to']],
            );
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('reference', 'like', "%{$search}%")
                    ->orWhereHas('listing', fn ($listings) => $listings
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('neighborhood', 'like', "%{$search}%"))
                    ->orWhereHas('tenant', fn ($tenants) => $tenants
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('owner', fn ($owners) => $owners
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $visits = $query->orderByRaw('COALESCE(scheduled_at, proposed_for, requested_for) DESC')
            ->orderByDesc('id')
            ->paginate(
                $filters['per_page'] ?? 20,
                ['*'],
                'page',
                $filters['page'] ?? 1,
            );

        return response()->json([
            'success' => true,
            'data' => VisitResource::collection($visits->items()),
            'pagination' => [
                'total' => $visits->total(),
                'current_page' => $visits->currentPage(),
                'last_page' => $visits->lastPage(),
                'has_more' => $visits->hasMorePages(),
            ],
        ]);
    }

    public function show(Visit $visit): JsonResponse
    {
        $visit->load([
            'listing.image',
            'tenant.profile',
            'owner.profile',
            'proposer.profile',
            'histories.actor.profile',
        ]);

        return response()->json([
            'success' => true,
            'data' => new VisitResource($visit),
            'history' => $this->historyPayload($visit->histories),
        ]);
    }

    public function history(Visit $visit): JsonResponse
    {
        $history = VisitStatusHistory::query()
            ->where('visit_id', $visit->id)
            ->with('actor.profile')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $this->historyPayload($history),
        ]);
    }

    private function historyPayload(iterable $history): array
    {
        return collect($history)->map(fn (VisitStatusHistory $item) => [
            'id' => $item->id,
            'action' => $item->action,
            'old_status' => $item->old_status,
            'new_status' => $item->new_status,
            'actor' => $item->actor ? [
                'id' => $item->actor->id,
                'name' => $item->actor->profile?->full_name ?: $item->actor->name,
            ] : null,
            'reason' => $item->reason,
            'metadata' => $item->metadata,
            'created_at' => $item->created_at?->toISOString(),
        ])->values()->all();
    }
}
