<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSupportController extends Controller
{
    public function stats(): JsonResponse
    {
        $query = SupportTicket::query();

        return response()->json([
            'success' => true,
            'data' => [
                'total' => (clone $query)->count(),
                'open' => (clone $query)->where('status', 'open')->count(),
                'pending' => (clone $query)->where('status', 'pending')->count(),
                'resolved' => (clone $query)->where('status', 'resolved')->count(),
                'closed' => (clone $query)->where('status', 'closed')->count(),
                'urgent' => (clone $query)->where('priority', 'urgent')->count(),
            ],
        ]);
    }

    public function agents(): JsonResponse
    {
        $agents = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($roles) => $roles
                ->where('roles.is_active', true)
                ->whereIn('roles.name', ['admin', 'admin_staff']))
            ->with('profile')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $user->isAdmin() || $user->hasAnyPermission([
                'admin.support.view',
                'admin.support.reply',
                'admin.support.manage',
            ]))
            ->values()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->profile?->full_name ?: $user->name,
                'is_active' => (bool) $user->is_active,
            ]);

        return response()->json(['success' => true, 'data' => $agents]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'priority' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = SupportTicket::query()
            ->with(['user.profile', 'listing.image', 'latestMessage.user.profile'])
            ->withCount('messages')
            ->orderByDesc('last_reply_at')
            ->orderByDesc('created_at');

        foreach (['status', 'priority', 'category'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function ($builder) use ($term) {
                $builder->where('ticket_number', 'like', "%{$term}%")
                    ->orWhere('subject', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('listing', fn ($listing) => $listing->where('title', 'like', "%{$term}%"));
            });
        }

        $tickets = $query->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );

        return response()->json([
            'success' => true,
            'data' => $tickets->getCollection()->map(fn (SupportTicket $ticket) => $this->payload($ticket, false))->values(),
            'pagination' => [
                'total' => $tickets->total(),
                'per_page' => $tickets->perPage(),
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'has_more' => $tickets->hasMorePages(),
            ],
        ]);
    }

    public function show(int $ticket): JsonResponse
    {
        $model = SupportTicket::query()
            ->with(['user.profile', 'listing.image', 'messages.user.profile'])
            ->withCount('messages')
            ->findOrFail($ticket);

        return response()->json([
            'success' => true,
            'data' => $this->payload($model, true),
        ]);
    }

    private function payload(SupportTicket $ticket, bool $withMessages): array
    {
        $user = $ticket->user;
        $latest = $ticket->latestMessage;

        return [
            'id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'user_id' => $ticket->user_id,
            'annonce_id' => $ticket->annonce_id,
            'subject' => $ticket->subject,
            'description' => $ticket->description,
            'category' => $ticket->category,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'attachment_url' => $ticket->attachment
                ? url("/api/v1/admin/support/tickets/{$ticket->id}/attachment")
                : null,
            'messages_count' => (int) ($ticket->messages_count ?? 0),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->profile?->full_name ?: $user->name,
                'account_type' => $user->isOwner() ? 'owner' : ($user->isTenant() ? 'tenant' : 'other'),
                'account_status' => $user->account_status,
                'is_active' => (bool) $user->is_active,
            ] : null,
            'listing' => $ticket->listing ? [
                'id' => $ticket->listing->id,
                'title' => $ticket->listing->title,
                'neighborhood' => $ticket->listing->neighborhood,
                'photo_url' => $ticket->listing->image?->url,
            ] : null,
            'last_message' => $latest ? [
                'id' => $latest->id,
                'message' => $latest->message,
                'sender_type' => $latest->sender_type,
                'sender_name' => $latest->user?->profile?->full_name ?: $latest->user?->name,
                'created_at' => $latest->created_at?->toISOString(),
            ] : null,
            'messages' => $withMessages ? $ticket->messages->sortBy('created_at')->values()->map(fn ($message) => [
                'id' => $message->id,
                'ticket_id' => $message->ticket_id,
                'user_id' => $message->user_id,
                'sender_type' => $message->sender_type,
                'sender_name' => $message->user?->profile?->full_name ?: $message->user?->name,
                'message' => $message->message,
                'is_read' => (bool) $message->is_read,
                'created_at' => $message->created_at?->toISOString(),
            ]) : null,
            'created_at' => $ticket->created_at?->toISOString(),
            'updated_at' => $ticket->updated_at?->toISOString(),
            'last_reply_at' => $ticket->last_reply_at?->toISOString(),
        ];
    }
}
