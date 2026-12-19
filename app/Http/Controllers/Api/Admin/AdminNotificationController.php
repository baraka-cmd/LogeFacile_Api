<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Support\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        $filters = $request->validate([
            'type' => ['nullable', 'string', 'max:80'],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'medium', 'high', 'urgent'])],
            'is_read' => ['nullable', 'boolean'],
            'is_archived' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'sort_by' => ['nullable', Rule::in(['created_at', 'updated_at', 'read_at'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->forActor($request);
        if (isset($filters['priority'])) $query->where('priority', $filters['priority']);
        if (isset($filters['type'])) {
            $targetType = match ($filters['type']) {
                'visit' => 'visit',
                'listing' => 'listing',
                'support' => 'support_ticket',
                'review_report' => 'listing_review_report',
                default => null,
            };
            $targetType
                ? $query->where('target_type', $targetType)
                : $query->where('type', $filters['type']);
        }
        if (array_key_exists('is_read', $filters)) $query->where('is_read', $filters['is_read']);
        if (array_key_exists('is_archived', $filters) && $this->hasColumn('is_archived')) {
            $query->where('is_archived', $filters['is_archived']);
        }
        if (!empty($filters['search'])) {
            $term = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('body', 'like', $term));
        }
        $sort = $filters['sort_by'] ?? 'created_at';
        $direction = $filters['sort_direction'] ?? 'desc';
        $page = $query->orderBy($sort, $direction)->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'success' => true,
            'message' => 'Notifications administratives récupérées.',
            'data' => $page->getCollection()->map(fn ($notification) => $this->formatNotification($notification)),
            'pagination' => [
                'total' => $page->total(), 'count' => $page->count(),
                'per_page' => $page->perPage(), 'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(), 'has_more' => $page->hasMorePages(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorizeNotifications($request);
        $notification = $this->forActor($request)->whereKey($id)->firstOrFail();
        return response()->json(['success' => true, 'data' => $this->formatNotification($notification)]);
    }

    public function unread(Request $request): JsonResponse
    {
        $request->merge(['is_read' => false, 'is_archived' => false]);
        return $this->index($request);
    }

    public function read(Request $request): JsonResponse
    {
        $request->merge(['is_read' => true]);
        return $this->index($request);
    }

    public function archived(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        abort_unless($this->hasColumn('is_archived'), Response::HTTP_NOT_IMPLEMENTED,
            'L’archivage n’est pas disponible sur ce schéma.');
        $page = $this->forActor($request)->where('is_archived', true)
            ->latest('created_at')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        return $this->paginatedResponse($page);
    }

    public function urgent(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        $query = $this->forActor($request)->where('is_read', false);
        if ($this->hasColumn('priority')) $query->where('priority', 'urgent');
        else $query->where('type', 'support_urgent');
        return response()->json(['success' => true, 'data' => $query->latest()->limit(100)->get()
            ->map(fn ($n) => $this->formatNotification($n))]);
    }

    public function highPriority(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        $query = $this->forActor($request)->where('is_read', false);
        if ($this->hasColumn('priority')) $query->whereIn('priority', ['high', 'urgent']);
        else $query->whereIn('type', ['support_urgent', 'system']);
        return response()->json(['success' => true, 'data' => $query->latest()->limit(100)->get()
            ->map(fn ($n) => $this->formatNotification($n))]);
    }

    public function byType(Request $request, string $type): JsonResponse
    {
        $this->authorizeNotifications($request);
        return response()->json(['success' => true, 'data' => $this->forActor($request)
            ->where('type', $type)->latest()->limit(100)->get()
            ->map(fn ($n) => $this->formatNotification($n))]);
    }

    public function recent(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        $limit = min(max((int) $request->query('limit', 20), 1), 100);
        return response()->json(['success' => true, 'data' => $this->forActor($request)
            ->latest()->limit($limit)->get()->map(fn ($n) => $this->formatNotification($n))]);
    }

    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $notification = $this->forActor($request)->whereKey($id)->firstOrFail();
        $notification->markAsRead();
        return response()->json(['success' => true, 'data' => $this->formatNotification($notification->fresh())]);
    }

    public function markAsUnread(Request $request, int $id): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $notification = $this->forActor($request)->whereKey($id)->firstOrFail();
        $notification->markAsUnread();
        return response()->json(['success' => true, 'data' => $this->formatNotification($notification->fresh())]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $count = $this->forActor($request)->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now(), 'updated_at' => now()]);
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function bulkMarkAsRead(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer', 'distinct']]);
        $count = $this->forActor($request)->whereIn('id', $data['ids'])
            ->update(['is_read' => true, 'read_at' => now(), 'updated_at' => now()]);
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        abort_unless($this->hasColumn('is_archived'), Response::HTTP_NOT_IMPLEMENTED);
        $notification = $this->forActor($request)->whereKey($id)->firstOrFail();
        $notification->forceFill(['is_archived' => true, 'archived_at' => now()])->save();
        return response()->json(['success' => true, 'data' => $this->formatNotification($notification)]);
    }

    public function unarchive(Request $request, int $id): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        abort_unless($this->hasColumn('is_archived'), Response::HTTP_NOT_IMPLEMENTED);
        $notification = $this->forActor($request)->whereKey($id)->firstOrFail();
        $notification->forceFill(['is_archived' => false, 'archived_at' => null])->save();
        return response()->json(['success' => true, 'data' => $this->formatNotification($notification)]);
    }

    public function archiveAllRead(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        abort_unless($this->hasColumn('is_archived'), Response::HTTP_NOT_IMPLEMENTED);
        $count = $this->forActor($request)->where('is_read', true)->where('is_archived', false)
            ->update(['is_archived' => true, 'archived_at' => now(), 'updated_at' => now()]);
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function bulkArchive(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        abort_unless($this->hasColumn('is_archived'), Response::HTTP_NOT_IMPLEMENTED);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer', 'distinct']]);
        $count = $this->forActor($request)->whereIn('id', $data['ids'])
            ->update(['is_archived' => true, 'archived_at' => now(), 'updated_at' => now()]);
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $notification = $this->forActor($request)->whereKey($id)->firstOrFail();
        $notification->delete();
        return response()->json(['success' => true]);
    }

    public function bulkDelete(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer', 'distinct']]);
        $count = $this->forActor($request)->whereIn('id', $data['ids'])->delete();
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function deleteAllRead(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $count = $this->forActor($request)->where('is_read', true)->delete();
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function deleteAllArchived(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        abort_unless($this->hasColumn('is_archived'), Response::HTTP_NOT_IMPLEMENTED);
        $count = $this->forActor($request)->where('is_archived', true)->delete();
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function clearAll(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request, true);
        $count = $this->forActor($request)->delete();
        return response()->json(['success' => true, 'data' => ['count' => (int) $count]]);
    }

    public function statsCount(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        return response()->json(['success' => true, 'data' => ['count' => $this->forActor($request)->count()]]);
    }

    public function statsUnreadCount(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        return response()->json(['success' => true, 'data' => ['count' => $this->forActor($request)->where('is_read', false)->count()]]);
    }

    public function statsByType(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        return response()->json(['success' => true, 'data' => $this->forActor($request)
            ->selectRaw('type, COUNT(*) as count')->groupBy('type')->pluck('count', 'type')]);
    }

    public function statsByPriority(Request $request): JsonResponse
    {
        $this->authorizeNotifications($request);
        if (! $this->hasColumn('priority')) {
            return response()->json(['success' => true, 'data' => []]);
        }
        return response()->json(['success' => true, 'data' => $this->forActor($request)
            ->selectRaw('priority, COUNT(*) as count')->groupBy('priority')->pluck('count', 'priority')]);
    }

    private function authorizeNotifications(Request $request, bool $write = false): void
    {
        $user = $request->user();
        $allowed = $write
            ? ($user && ($user->isAdmin() || $user->hasPermission('admin.notifications.manage')))
            : ($user && ($user->isAdmin()
                || $user->hasPermission('admin.notifications.view')
                || $user->hasPermission('admin.notifications.manage')));

        abort_unless($allowed, Response::HTTP_FORBIDDEN,
            'Vous ne disposez pas de la permission nécessaire.');
    }

    private function forActor(Request $request)
    {
        return Notification::query()->where('user_id', $request->user()->id);
    }

    private function formatNotification(Notification $notification): array
    {
        return [
            'id' => $notification->id,
            'title' => $notification->title,
            'body' => $notification->body,
            'type' => match ($notification->target_type) {
                'visit' => 'visit',
                'listing' => 'listing',
                'support_ticket' => 'support',
                'listing_review_report' => 'review_report',
                default => $notification->type,
            },
            'priority' => $notification->priority ?? 'normal',
            'data' => $notification->data,
            'metadata' => $notification->data,
            'target_type' => $notification->target_type,
            'target_id' => $notification->target_id,
            'is_read' => (bool) $notification->is_read,
            'read_at' => $notification->read_at?->toIso8601String(),
            'is_archived' => (bool) ($notification->is_archived ?? false),
            'archived_at' => $notification->archived_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
            'image' => $notification->image,
            'icon' => $notification->icon,
        ];
    }

    private function hasColumn(string $column): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('notifications', $column);
    }

    private function paginatedResponse($page): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn ($n) => $this->formatNotification($n)),
            'pagination' => [
                'total' => $page->total(), 'count' => $page->count(),
                'per_page' => $page->perPage(), 'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(), 'has_more' => $page->hasMorePages(),
            ],
        ]);
    }
}
