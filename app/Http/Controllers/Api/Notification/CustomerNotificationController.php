<?php

namespace App\Http\Controllers\Api\Notification;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\NotificationResource;
use App\Models\Support\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Media\MediaStorageService;

class CustomerNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 50), 1), 100);
        $notifications = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->latest('id')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data' => NotificationResource::collection($notifications),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->where('is_read', false)
            ->count();

        return response()->json([
            'success' => true,
            'data' => ['unread_count' => $count],
        ]);
    }

    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $notification = $this->findForUser($request, $id);
        if (!$notification) {
            return $this->notFound();
        }

        $notification->markAsRead();

        return response()->json([
            'success' => true,
            'data' => new NotificationResource($notification->fresh()),
        ]);
    }

    public function markAsUnread(Request $request, int $id): JsonResponse
    {
        $notification = $this->findForUser($request, $id);
        if (!$notification) {
            return $this->notFound();
        }

        $notification->markAsUnread();

        return response()->json([
            'success' => true,
            'data' => new NotificationResource($notification->fresh()),
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $count = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return response()->json([
            'success' => true,
            'data' => ['updated_count' => $count],
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $notification = $this->findForUser($request, $id);
        if (!$notification) {
            return $this->notFound();
        }

        $notification->update(['is_active' => false]);

        return response()->json(['success' => true]);
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        $notification = Notification::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($id)
            ->where('is_active', false)
            ->first();

        if (!$notification) {
            return $this->notFound();
        }

        $notification->update(['is_active' => true]);

        return response()->json([
            'success' => true,
            'data' => $this->resource($notification->fresh()),
        ]);
    }

    public function clearAll(Request $request): JsonResponse
    {
        $count = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'data' => ['updated_count' => $count],
        ]);
    }

    private function findForUser(Request $request, int $id): ?Notification
    {
        return Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->whereKey($id)
            ->first();
    }

    private function resource(Notification $notification): array
    {
        return [
            'id' => $notification->id,
            'title' => $notification->title,
            'body' => $notification->body,
            'type' => $notification->type,
            'image_url' => $notification->image
                ? app(MediaStorageService::class)->url($notification->image)
                : null,
            'target_type' => $notification->target_type,
            'target_id' => $notification->target_id,
            'is_read' => (bool) $notification->is_read,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
            'is_archived' => false,
            'is_server_notification' => true,
        ];
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Notification introuvable.',
        ], 404);
    }
}
