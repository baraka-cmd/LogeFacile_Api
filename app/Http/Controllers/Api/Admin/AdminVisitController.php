<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminVisitController extends Controller
{
    public function stats(): JsonResponse
    {
        $query = Visit::query();

        return response()->json([
            'success' => true,
            'data' => [
                'total' => (clone $query)->count(),
                'pending' => (clone $query)->where('status', 'pending')->count(),
                'awaiting_tenant_confirmation' => (clone $query)->where('status', 'awaiting_tenant_confirmation')->count(),
                'reschedule_pending' => (clone $query)->where('status', 'reschedule_pending')->count(),
                'confirmed' => (clone $query)->where('status', 'confirmed')->count(),
                'completed' => (clone $query)->where('status', 'completed')->count(),
                'cancelled' => (clone $query)->where('status', 'cancelled')->count(),
                'no_show' => (clone $query)->where('status', 'no_show')->count(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin() || $request->user()->hasAnyPermission(['admin.visits.view']), 403);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', Visit::STATUSES)],
            'search' => ['nullable', 'string', 'max:120'],
            'listing_id' => ['nullable', 'integer'],
            'owner_id' => ['nullable', 'integer'],
            'tenant_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Visit::query()->with([
            'listing:id,title,neighborhood,property_type,monthly_rent,currency',
            'tenant:id,name,account_status,is_active',
            'tenant.profile:user_id,first_name,last_name',
            'owner:id,name,account_status,is_active',
            'owner.profile:user_id,first_name,last_name',
        ]);

        foreach (['status', 'listing_id', 'owner_id', 'tenant_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function ($builder) use ($term) {
                $builder->where('reference', 'like', "%{$term}%")
                    ->orWhere('id', ctype_digit($term) ? (int) $term : -1)
                    ->orWhereHas('listing', fn ($listing) => $listing->where('title', 'like', "%{$term}%"))
                    ->orWhereHas('tenant', fn ($user) => $user->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('owner', fn ($user) => $user->where('name', 'like', "%{$term}%"));
            });
        }

        $visits = $query->latest('created_at')->paginate(
            $filters['per_page'] ?? 25,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );

        return response()->json([
            'success' => true,
            'data' => $visits->getCollection()->map(fn (Visit $visit) => $this->payload($visit))->values(),
            'summary' => [
                'total' => $visits->total(),
                'pending' => (clone $query)->where('status', 'pending')->count(),
                'confirmed' => (clone $query)->where('status', 'confirmed')->count(),
                'completed' => (clone $query)->where('status', 'completed')->count(),
            ],
            'pagination' => [
                'total' => $visits->total(),
                'current_page' => $visits->currentPage(),
                'last_page' => $visits->lastPage(),
                'per_page' => $visits->perPage(),
                'has_more' => $visits->hasMorePages(),
            ],
        ]);
    }

    public function show(Visit $visit): JsonResponse
    {
        abort_unless(request()->user()->isAdmin() || request()->user()->hasAnyPermission(['admin.visits.view_details']), 403);
        $visit->load([
            'listing:id,title,neighborhood,property_type,monthly_rent,currency',
            'tenant:id,name,account_status,is_active',
            'tenant.profile:user_id,first_name,last_name',
            'owner:id,name,account_status,is_active',
            'owner.profile:user_id,first_name,last_name',
            'histories',
        ]);

        $data = $this->payload($visit);
        $data['history'] = $visit->histories->map(fn ($event) => [
            'id' => $event->id,
            'action' => $event->action,
            'old_status' => $event->old_status,
            'new_status' => $event->new_status,
            'reason' => $event->reason,
            'created_at' => $event->created_at?->toISOString(),
        ])->values();

        return response()->json(['success' => true, 'data' => $data]);
    }

    private function payload(Visit $visit): array
    {
        $person = fn ($user) => $user ? [
            'id' => $user->id,
            'name' => $user->profile?->full_name ?: trim(($user->profile?->first_name ?? '').' '.($user->profile?->last_name ?? '')) ?: $user->name,
            'account_status' => $user->account_status,
            'is_active' => (bool) $user->is_active,
        ] : null;

        return [
            'id' => $visit->id,
            'reference' => $visit->reference,
            'status' => $visit->status,
            'requested_at' => $visit->created_at?->toISOString(),
            'requested_for' => $visit->requested_for?->toISOString(),
            'proposed_for' => $visit->proposed_for?->toISOString(),
            'scheduled_at' => $visit->scheduled_at?->toISOString(),
            'confirmed_at' => $visit->confirmed_at?->toISOString(),
            'completed_at' => $visit->completed_at?->toISOString(),
            'cancelled_at' => $visit->cancelled_at?->toISOString(),
            'message' => $visit->message,
            'rejection_reason' => $visit->rejection_reason,
            'cancellation_reason' => $visit->cancellation_reason,
            'no_show_by' => $visit->no_show_by,
            'no_show_reason' => $visit->no_show_reason,
            'no_show_reported_by' => $visit->no_show_reported_by,
            'listing' => $visit->listing ? [
                'id' => $visit->listing->id,
                'title' => $visit->listing->title,
                'neighborhood' => $visit->listing->neighborhood,
                'property_type' => $visit->listing->property_type,
                'monthly_rent' => $visit->listing->monthly_rent,
                'currency' => $visit->listing->currency,
            ] : null,
            'tenant' => $person($visit->tenant),
            'owner' => $person($visit->owner),
            'created_at' => $visit->created_at?->toISOString(),
            'updated_at' => $visit->updated_at?->toISOString(),
        ];
    }
}
