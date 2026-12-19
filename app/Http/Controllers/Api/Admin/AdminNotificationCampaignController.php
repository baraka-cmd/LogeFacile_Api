<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\StoreNotificationCampaignRequest;
use App\Models\Admin\AdminLog;
use App\Models\Support\NotificationCampaign;
use App\Models\Support\NotificationCampaignDelivery;
use App\Services\Notification\AdminNotificationCampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AdminNotificationCampaignController extends Controller
{
    public function __construct(private readonly AdminNotificationCampaignService $campaignService) {}

    public function index(Request $request): JsonResponse
    {
        $this->requireCampaignView($request);
        $filters = $request->validate([
            'status' => ['nullable', 'in:draft,review_pending,scheduled,processing,sending,sent,partially_sent,partial,failed,cancelled'],
            'audience' => ['nullable', 'in:all,tenant,owner'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = NotificationCampaign::query()->with(['creator:id,name', 'approver:id,name']);
        if (isset($filters['status'])) {
            match ($filters['status']) {
                'sending' => $query->whereIn('status', ['processing', 'sending']),
                'partially_sent' => $query->whereIn('status', ['partially_sent', 'partial']),
                default => $query->where('status', $filters['status']),
            };
        }
        if (isset($filters['audience'])) $query->where('audience', $filters['audience']);
        if (! empty($filters['search'])) {
            $term = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(fn ($builder) => $builder
                ->where('name', 'like', $term)
                ->orWhere('title', 'like', $term)
                ->orWhere('body', 'like', $term));
        }

        return response()->json([
            'success' => true,
            'data' => $query->latest('id')->paginate($filters['per_page'] ?? 25),
        ]);
    }

    public function store(StoreNotificationCampaignRequest $request): JsonResponse
    {
        $this->requireCampaignManage($request);
        $data = $request->validated();
        abort_unless(($data['channels'] ?? []) === ['in_app'], Response::HTTP_UNPROCESSABLE_ENTITY,
            'Seul le canal intégré à l’application est actuellement configuré.');

        $campaign = DB::transaction(function () use ($request, $data) {
            $campaign = NotificationCampaign::create([
                ...$data,
                'created_by' => $request->user()->id,
                'status' => 'draft',
                'requires_approval' => $data['audience'] === 'all',
                'approved_by' => null,
                'approved_at' => null,
                'review_submitted_at' => null,
                'review_note' => null,
            ]);
            $this->logChange($request, 'create_notification_campaign', $campaign, null, [
                'name' => $campaign->name,
                'audience' => $campaign->audience,
                'channels' => $campaign->channels,
                'requires_approval' => $campaign->requires_approval,
            ]);
            return $campaign;
        });

        return response()->json(['success' => true, 'data' => $campaign], Response::HTTP_CREATED);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignView($request);
        $campaign = NotificationCampaign::query()
            ->with(['creator:id,name', 'approver:id,name'])
            ->withCount([
                'deliveries as pending_deliveries_count' => fn ($q) => $q->where('status', 'pending'),
                'deliveries as processing_deliveries_count' => fn ($q) => $q->where('status', 'processing'),
                'deliveries as sent_deliveries_count' => fn ($q) => $q->where('status', 'sent'),
                'deliveries as failed_deliveries_count' => fn ($q) => $q->where('status', 'failed'),
                'deliveries as skipped_deliveries_count' => fn ($q) => $q->where('status', 'skipped'),
            ])->findOrFail($id);

        $campaign->setAttribute('history', AdminLog::query()
            ->with('user:id,name')
            ->where('target_type', NotificationCampaign::class)
            ->where('target_id', (string) $campaign->id)
            ->latest('id')
            ->limit(50)
            ->get(['id', 'user_id', 'action', 'description', 'old_data', 'new_data', 'created_at'])
            ->map(fn ($log) => [
                'id' => $log->id,
                'actor' => $log->user?->name,
                'action' => $log->action,
                'description' => $log->description,
                'old_data' => $log->old_data,
                'new_data' => $log->new_data,
                'created_at' => $log->created_at?->toIso8601String(),
            ]));

        return response()->json(['success' => true, 'data' => $campaign]);
    }

    public function update(StoreNotificationCampaignRequest $request, int $id): JsonResponse
    {
        $this->requireCampaignManage($request);
        $data = $request->validated();
        abort_unless(($data['channels'] ?? []) === ['in_app'], Response::HTTP_UNPROCESSABLE_ENTITY,
            'Seul le canal intégré à l’application est actuellement configuré.');

        $campaign = DB::transaction(function () use ($request, $id, $data) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($campaign->status === 'draft', Response::HTTP_CONFLICT,
                'Seules les campagnes brouillon peuvent être modifiées.');
            $old = $campaign->only(['name', 'title', 'body', 'audience', 'channels', 'approved_by', 'approved_at']);
            $campaign->update([
                ...$data,
                'requires_approval' => $data['audience'] === 'all',
                'approved_by' => null,
                'approved_at' => null,
                'review_submitted_at' => null,
                'review_note' => null,
            ]);
            $this->logChange($request, 'update_notification_campaign', $campaign, $old,
                $campaign->only(['name', 'title', 'body', 'audience', 'channels', 'requires_approval']));
            return $campaign->fresh();
        });

        return response()->json(['success' => true, 'data' => $campaign]);
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $campaign = NotificationCampaign::query()->findOrFail($id);
        Gate::forUser($request->user())->authorize('preview', $campaign);
        abort_unless($campaign->status === 'draft', Response::HTTP_CONFLICT,
            'La prévisualisation est réservée aux brouillons.');
        $preview = $this->campaignService->preview($campaign->audience);
        $this->logChange($request, 'preview_notification_campaign', $campaign, null, $preview);

        return response()->json(['success' => true, 'data' => [
            'campaign_id' => $campaign->id,
            ...$preview,
        ]]);
    }

    public function submitReview(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignManage($request);
        $campaign = DB::transaction(function () use ($request, $id) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($campaign->status === 'draft', Response::HTTP_CONFLICT,
                'Seul un brouillon peut être soumis à vérification.');
            $campaign->forceFill([
                'status' => 'review_pending',
                'review_submitted_at' => now(),
            ])->save();
            $this->logChange($request, 'submit_notification_campaign_review', $campaign,
                ['status' => 'draft'], ['status' => 'review_pending']);
            return $campaign;
        });
        return response()->json(['success' => true, 'data' => $campaign], Response::HTTP_ACCEPTED);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignBroadcast($request);
        $campaign = DB::transaction(function () use ($request, $id) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($campaign->status === 'review_pending', Response::HTTP_CONFLICT,
                'Cette campagne n’est pas en attente d’approbation.');
            abort_unless((int) $campaign->created_by !== (int) $request->user()->id,
                Response::HTTP_FORBIDDEN, 'Le créateur ne peut pas approuver sa propre campagne.');
            $campaign->forceFill([
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'review_note' => null,
                'status' => 'draft',
            ])->save();
            $this->logChange($request, 'approve_notification_campaign', $campaign,
                ['status' => 'review_pending'], ['status' => 'draft', 'approved_by' => $request->user()->id]);
            return $campaign;
        });
        return response()->json(['success' => true, 'data' => $campaign]);
    }


    public function rejectReview(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignBroadcast($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $campaign = DB::transaction(function () use ($request, $id, $data) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($campaign->status === 'review_pending', Response::HTTP_CONFLICT,
                'Cette campagne n’est pas en attente de vérification.');
            abort_unless((int) $campaign->created_by !== (int) $request->user()->id,
                Response::HTTP_FORBIDDEN, 'Le créateur ne peut pas refuser sa propre campagne.');
            $campaign->forceFill([
                'status' => 'draft',
                'approved_by' => null,
                'approved_at' => null,
                'review_note' => trim($data['reason']),
            ])->save();
            $this->logChange($request, 'reject_notification_campaign_review', $campaign,
                ['status' => 'review_pending'], ['status' => 'draft', 'review_note' => trim($data['reason'])]);
            return $campaign;
        });
        return response()->json(['success' => true, 'data' => $campaign]);
    }

    public function schedule(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignBroadcast($request);
        $this->ensureCampaignDistributionEnabled();
        $data = $request->validate(['scheduled_at' => ['required', 'date', 'after:now']]);
        abort_if(config('queue.default') === 'sync', Response::HTTP_SERVICE_UNAVAILABLE,
            'Une file asynchrone doit être configurée pour planifier une campagne.');

        $campaign = DB::transaction(function () use ($request, $id, $data) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($campaign->status === 'draft', Response::HTTP_CONFLICT,
                'Seules les campagnes validées peuvent être planifiées.');
            abort_if($campaign->requires_approval && ! $campaign->approved_at,
                Response::HTTP_FORBIDDEN, 'Cette campagne doit être approuvée avant sa planification.');
            $this->campaignService->snapshot($campaign);
            $campaign->forceFill(['status' => 'scheduled', 'scheduled_at' => $data['scheduled_at']])->save();
            $this->logChange($request, 'schedule_notification_campaign', $campaign,
                ['status' => 'draft'], ['status' => 'scheduled', 'scheduled_at' => $campaign->scheduled_at?->toIso8601String()]);
            return $campaign;
        });

        return response()->json(['success' => true, 'data' => $campaign->fresh()], Response::HTTP_ACCEPTED);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignBroadcast($request);
        $this->ensureCampaignDistributionEnabled();
        abort_if(config('queue.default') === 'sync', Response::HTTP_SERVICE_UNAVAILABLE,
            'Une file asynchrone doit être configurée pour diffuser une campagne.');

        $campaign = DB::transaction(function () use ($request, $id) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($campaign->status === 'draft', Response::HTTP_CONFLICT,
                'Seules les campagnes brouillon validées peuvent être lancées.');
            abort_if($campaign->requires_approval && ! $campaign->approved_at,
                Response::HTTP_FORBIDDEN, 'Cette campagne doit être approuvée avant son envoi.');
            $this->campaignService->snapshot($campaign);
            $campaign->forceFill(['status' => 'processing', 'scheduled_at' => null])->save();
            $this->campaignService->dispatch($campaign);
            $this->logChange($request, 'send_notification_campaign', $campaign,
                ['status' => 'draft'], ['status' => 'processing', 'audience_snapshot_at' => $campaign->audience_snapshot_at]);
            return $campaign;
        });

        return response()->json(['success' => true, 'data' => $campaign->fresh()], Response::HTTP_ACCEPTED);
    }


    public function retry(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignBroadcast($request);
        $this->ensureCampaignDistributionEnabled();
        abort_if(config('queue.default') === 'sync', Response::HTTP_SERVICE_UNAVAILABLE,
            'Une file asynchrone doit être configurée pour reprendre une campagne.');

        $campaign = DB::transaction(function () use ($request, $id) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($campaign->status, ['failed', 'partially_sent', 'partial'], true),
                Response::HTTP_CONFLICT, 'Seules les campagnes en échec ou partiellement envoyées peuvent être reprises.');
            abort_unless($campaign->audience_snapshot_at !== null,
                Response::HTTP_CONFLICT, 'Aucun instantané de destinataires n’est disponible pour cette campagne.');
            abort_if(! $campaign->deliveries()->whereIn('status', ['failed', 'processing', 'pending'])->exists(),
                Response::HTTP_CONFLICT, 'Aucun destinataire en échec ne peut être repris.');

            $campaign->deliveries()->whereIn('status', ['failed', 'processing', 'pending'])->update([
                'status' => 'pending',
                'error_code' => null,
                'processed_at' => null,
                'updated_at' => now(),
            ]);
            $campaign->forceFill([
                'status' => 'processing',
                'completed_at' => null,
                'last_error' => null,
            ])->save();
            $this->campaignService->dispatch($campaign);
            $this->logChange($request, 'retry_notification_campaign', $campaign,
                ['status' => 'failed_or_partial'], ['status' => 'processing']);
            return $campaign;
        });

        return response()->json(['success' => true, 'data' => $campaign->fresh()], Response::HTTP_ACCEPTED);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignBroadcast($request);
        $campaign = DB::transaction(function () use ($request, $id) {
            $campaign = NotificationCampaign::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($campaign->status, ['draft', 'review_pending', 'scheduled'], true),
                Response::HTTP_CONFLICT, 'Cette campagne a déjà commencé et ne peut plus être annulée.');
            $old = ['status' => $campaign->status];
            $campaign->forceFill(['status' => 'cancelled', 'scheduled_at' => null])->save();
            $this->logChange($request, 'cancel_notification_campaign', $campaign, $old, ['status' => 'cancelled']);
            return $campaign;
        });
        return response()->json(['success' => true, 'data' => $campaign]);
    }

    public function recipients(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignView($request);
        $campaign = NotificationCampaign::query()->findOrFail($id);
        Gate::forUser($request->user())->authorize('viewRecipients', $campaign);

        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,processing,sent,failed,skipped'],
            'channel' => ['nullable', 'in:in_app'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = NotificationCampaignDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->with('user:id,name');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['search'])) {
            $term = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->whereHas('user', fn ($userQuery) => $userQuery
                ->where('name', 'like', $term)
                ->orWhere('email', 'like', $term));
        }

        $campaignChannels = $campaign->channels ?? ['in_app'];
        if (isset($filters['channel']) && ! in_array($filters['channel'], $campaignChannels, true)) {
            $query->whereRaw('1 = 0');
        }

        $deliveries = $query->orderBy('id')->paginate($filters['per_page'] ?? 25);
        $this->logChange($request, 'view_notification_campaign_recipients', $campaign, null, [
            'status_filter' => $filters['status'] ?? null,
            'channel_filter' => $filters['channel'] ?? null,
            'search_used' => ! empty($filters['search']),
            'page' => $deliveries->currentPage(),
            'per_page' => $deliveries->perPage(),
        ]);
        $channel = $campaignChannels[0] ?? 'in_app';
        $deliveries->getCollection()->transform(fn ($delivery) => [
            'id' => $delivery->id,
            'user' => $delivery->user ? ['id' => $delivery->user->id, 'name' => $delivery->user->name] : null,
            'channel' => $channel,
            'status' => $delivery->status,
            'attempts' => $delivery->attempts,
            'error_code' => $delivery->error_code,
            'sent_at' => $delivery->sent_at?->toIso8601String(),
            'processed_at' => $delivery->processed_at?->toIso8601String(),
            'delivered_at' => $delivery->delivered_at?->toIso8601String(),
        ]);

        return response()->json(['success' => true, 'data' => $deliveries]);
    }

    public function statistics(Request $request, int $id): JsonResponse
    {
        $this->requireCampaignView($request);
        $campaign = NotificationCampaign::query()->findOrFail($id);
        $counts = $campaign->deliveries()->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')->pluck('aggregate', 'status');
        return response()->json(['success' => true, 'data' => [
            'status' => $campaign->status,
            'total_recipients' => (int) $campaign->total_recipients,
            'pending' => (int) ($counts['pending'] ?? 0),
            'processing' => (int) ($counts['processing'] ?? 0),
            'sent' => (int) ($counts['sent'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
            'skipped' => (int) ($counts['skipped'] ?? 0),
            'delivery_confirmed' => (int) ($counts['delivered'] ?? 0),
            'delivery_confirmation_available' => false,
        ]]);
    }

    private function ensureCampaignDistributionEnabled(): void
    {
        abort_unless(config('notifications.campaigns_enabled', true),
            Response::HTTP_SERVICE_UNAVAILABLE,
            'La distribution des campagnes est temporairement désactivée par l’administration.');
    }

    private function requireCampaignView(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && Gate::forUser($user)->allows('viewAny', NotificationCampaign::class),
            Response::HTTP_FORBIDDEN, 'Vous ne disposez pas de la permission nécessaire.');
    }

    private function requireCampaignManage(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && Gate::forUser($user)->allows('manage', NotificationCampaign::class),
            Response::HTTP_FORBIDDEN, 'Vous ne disposez pas de la permission nécessaire.');
    }

    private function requireCampaignBroadcast(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && Gate::forUser($user)->allows('broadcast', NotificationCampaign::class),
            Response::HTTP_FORBIDDEN, 'Vous ne disposez pas de la permission nécessaire.');
    }


    private function logChange(Request $request, string $action, NotificationCampaign $campaign, ?array $old, ?array $new): void
    {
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
