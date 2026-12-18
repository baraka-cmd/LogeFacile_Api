<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\StoreNotificationCampaignRequest;
use App\Models\Admin\AdminLog;
use App\Models\Support\NotificationCampaign;
use App\Services\Notification\AdminNotificationCampaignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminNotificationCampaignController extends Controller
{
    public function __construct(
        private readonly AdminNotificationCampaignService $campaignService
    ) {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:draft,scheduled,processing,sent,partial,failed,cancelled'],
            'audience' => ['nullable', 'in:all,tenant,owner,client,seller'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = NotificationCampaign::query()->with('creator:id,name');
        foreach (['status', 'audience'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $query->latest()->paginate($filters['per_page'] ?? 25),
        ]);
    }

    public function store(StoreNotificationCampaignRequest $request)
    {
        $campaign = DB::transaction(function () use ($request) {
            $campaign = NotificationCampaign::create([
                ...$request->validated(),
                'created_by' => $request->user()->id,
                'status' => 'draft',
            ]);
            $this->logChange($request, 'create_notification_campaign', $campaign, null, [
                'title' => $campaign->title,
                'audience' => $campaign->audience,
                'channels' => $campaign->channels,
            ]);

            return $campaign;
        });

        return response()->json(['success' => true, 'data' => $campaign], 201);
    }

    public function show(int $id)
    {
        $campaign = NotificationCampaign::query()
            ->with('creator:id,name')
            ->withCount([
                'deliveries as pending_deliveries_count' => fn ($query) => $query->where('status', 'pending'),
                'deliveries as processing_deliveries_count' => fn ($query) => $query->where('status', 'processing'),
            ])
            ->findOrFail($id);

        return response()->json(['success' => true, 'data' => $campaign]);
    }

    public function update(StoreNotificationCampaignRequest $request, int $id)
    {
        $campaign = NotificationCampaign::query()->findOrFail($id);
        abort_unless($campaign->status === 'draft', 409, 'Seules les campagnes brouillon peuvent être modifiées.');
        $old = $campaign->only(['title', 'audience', 'channels']);

        DB::transaction(function () use ($request, $campaign, $old) {
            $campaign->update($request->validated());
            $this->logChange($request, 'update_notification_campaign', $campaign, $old, [
                'title' => $campaign->title,
                'audience' => $campaign->audience,
                'channels' => $campaign->channels,
            ]);
        });

        return response()->json(['success' => true, 'data' => $campaign->fresh()]);
    }

    public function schedule(Request $request, int $id)
    {
        $data = $request->validate(['scheduled_at' => ['required', 'date', 'after:now']]);
        $campaign = NotificationCampaign::query()->findOrFail($id);
        abort_unless($campaign->status === 'draft', 409, 'Seules les campagnes brouillon peuvent être programmées.');
        abort_if(config('queue.default') === 'sync', 503, 'La file d’attente doit être asynchrone pour programmer une campagne.');

        DB::transaction(function () use ($request, $campaign, $data) {
            $campaign->update([
                'status' => 'scheduled',
                'scheduled_at' => $data['scheduled_at'],
            ]);
            $this->campaignService->dispatch($campaign);
            $this->logChange($request, 'schedule_notification_campaign', $campaign, [
                'status' => 'draft',
            ], [
                'status' => 'scheduled',
                'scheduled_at' => $campaign->scheduled_at->toIso8601String(),
            ]);
        });

        return response()->json(['success' => true, 'data' => $campaign->fresh()], 202);
    }

    public function send(Request $request, int $id)
    {
        $campaign = NotificationCampaign::query()->findOrFail($id);
        abort_unless($campaign->status === 'draft', 409, 'Seules les campagnes brouillon peuvent être envoyées.');
        abort_if(config('queue.default') === 'sync', 503, 'La file d’attente doit être asynchrone pour diffuser une campagne.');

        DB::transaction(function () use ($request, $campaign) {
            $campaign->update(['status' => 'processing']);
            $this->campaignService->dispatch($campaign);
            $this->logChange($request, 'send_notification_campaign', $campaign, [
                'status' => 'draft',
            ], [
                'status' => 'processing',
                'audience' => $campaign->audience,
            ]);
        });

        return response()->json(['success' => true, 'data' => $campaign->fresh()], 202);
    }

    public function cancel(Request $request, int $id)
    {
        $campaign = NotificationCampaign::query()->findOrFail($id);
        abort_unless(in_array($campaign->status, ['draft', 'scheduled'], true), 409, 'Cette campagne ne peut plus être annulée.');
        $old = ['status' => $campaign->status];

        DB::transaction(function () use ($request, $campaign, $old) {
            $campaign->update([
                'status' => 'cancelled',
                'scheduled_at' => null,
            ]);
            $this->logChange($request, 'cancel_notification_campaign', $campaign, $old, [
                'status' => 'cancelled',
            ]);
        });

        return response()->json(['success' => true, 'data' => $campaign->fresh()]);
    }

    private function logChange(
        Request $request,
        string $action,
        NotificationCampaign $campaign,
        ?array $old,
        ?array $new
    ): void {
        AdminLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'module' => 'notifications',
            'description' => 'Gestion d’une campagne de notifications.',
            'target_type' => NotificationCampaign::class,
            'target_id' => (string) $campaign->id,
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