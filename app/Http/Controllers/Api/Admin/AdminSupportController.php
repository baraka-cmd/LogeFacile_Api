<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class AdminSupportController extends Controller
{
    public function stats(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'total' => (int) SupportTicket::query()->count(),
                'open' => (int) SupportTicket::query()->whereIn('status', ['open', 'reopened'])->count(),
                'pending' => (int) SupportTicket::query()->where('status', 'pending')->count(),
                'resolved' => (int) SupportTicket::query()->where('status', 'resolved')->count(),
                'closed' => (int) SupportTicket::query()->where('status', 'closed')->count(),
                'urgent' => (int) SupportTicket::query()->where('priority', 'urgent')
                    ->whereNotIn('status', ['resolved', 'closed'])->count(),
                'unread_user_messages' => (int) TicketMessage::query()
                    ->where('sender_type', 'user')
                    ->where('is_read', false)
                    ->whereHas('ticket')
                    ->count(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:open,pending,resolved,closed,reopened'],
            'priority' => ['nullable', 'string', 'in:low,medium,high,urgent'],
            'category' => ['nullable', 'string', 'in:listing_problem,fraud_suspicion,owner_problem,account_problem,favorite_problem,visit_problem,technical_problem,other'],
            'urgent_only' => ['nullable', 'boolean'],
            'unread_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = SupportTicket::query()
            ->with([
                'user.profile',
                'listing.image',
                'latestMessage.user.profile',
            ])
            ->withCount([
                'messages',
                'messages as unread_user_messages_count' => fn ($messages) => $messages
                    ->where('sender_type', 'user')
                    ->where('is_read', false),
            ])
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderByDesc('last_reply_at')
            ->orderByDesc('created_at');

        foreach (['status', 'priority', 'category'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['urgent_only'] ?? false) === true) {
            $query->where('priority', 'urgent')
                ->whereNotIn('status', ['resolved', 'closed']);
        }
        if (($filters['unread_only'] ?? false) === true) {
            $query->whereHas('messages', fn ($messages) => $messages
                ->where('sender_type', 'user')
                ->where('is_read', false));
        }
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($users) => $users
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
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
            'data' => $tickets->getCollection()->map(fn (SupportTicket $ticket) => $this->ticketPayload($ticket, false)),
            'pagination' => [
                'total' => $tickets->total(),
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'has_more' => $tickets->hasMorePages(),
            ],
        ]);
    }

    public function show(int $ticketId): JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);

        DB::transaction(function () use ($ticket) {
            $ticket->messages()
                ->where('sender_type', 'user')
                ->where('is_read', false)
                ->update(['is_read' => true, 'read_at' => now()]);
        });

        $ticket->load([
            'user.profile',
            'listing.image',
            'messages.user.profile',
        ])->loadCount([
            'messages',
            'messages as unread_user_messages_count' => fn ($messages) => $messages
                ->where('sender_type', 'user')
                ->where('is_read', false),
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->ticketPayload($ticket, true),
        ]);
    }

    public function reply(Request $request, int $ticketId): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:5', 'max:2000'],
            'attachment' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $storedPath = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $storedPath = $file->storeAs(
                'support/messages',
                Str::uuid().'.'.$file->extension(),
                'local',
            );
        }

        try {
            $message = DB::transaction(function () use ($request, $ticketId, $data, $storedPath) {
                $ticket = SupportTicket::query()
                    ->whereKey($ticketId)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_if($ticket->status === 'closed', Response::HTTP_CONFLICT, 'Ce ticket est fermé.');

                $message = TicketMessage::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $request->user()->id,
                    'message' => trim($data['message']),
                    'attachment' => $storedPath,
                    'sender_type' => 'admin',
                    'is_read' => false,
                ]);

                $oldStatus = $ticket->status;
                $ticket->forceFill([
                    'status' => 'pending',
                    'last_reply_at' => now(),
                    'resolved_at' => null,
                ])->save();

                AdminLog::log(
                    $request->user(),
                    'reply_support_ticket',
                    'support',
                    'Réponse au ticket '.$ticket->ticket_number,
                    ['status' => $oldStatus],
                    ['status' => 'pending', 'message_id' => $message->id],
                );

                return $message->load('user.profile');
            });

            return response()->json([
                'success' => true,
                'data' => $this->messagePayload($message),
            ], Response::HTTP_CREATED);
        } catch (\Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }
    }

    public function updateStatus(Request $request, int $ticketId): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:open,pending,resolved,closed,reopened'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $ticket = DB::transaction(function () use ($request, $ticketId, $data) {
            $ticket = SupportTicket::query()
                ->whereKey($ticketId)
                ->lockForUpdate()
                ->firstOrFail();

            $transitions = [
                'open' => ['pending', 'resolved', 'closed'],
                'pending' => ['open', 'resolved', 'closed'],
                'resolved' => ['reopened', 'closed'],
                'closed' => ['reopened'],
                'reopened' => ['open', 'pending', 'resolved', 'closed'],
            ];

            $oldStatus = $ticket->status;
            $newStatus = $data['status'];

            if ($oldStatus === $newStatus) {
                return $ticket->load(['user.profile', 'listing.image', 'latestMessage.user.profile']);
            }

            abort_unless(in_array($newStatus, $transitions[$oldStatus] ?? [], true), Response::HTTP_CONFLICT, 'Transition de statut non autorisée.');

            match ($newStatus) {
                'open' => $ticket->markAsOpen(),
                'pending' => $ticket->markAsPending(),
                'resolved' => $ticket->markAsResolved(),
                'closed' => $ticket->markAsClosed(),
                'reopened' => $ticket->markAsReopened(),
            };

            AdminLog::log(
                $request->user(),
                'change_support_ticket_status',
                'support',
                'Changement du statut du ticket '.$ticket->ticket_number,
                ['status' => $oldStatus],
                ['status' => $newStatus, 'note' => $data['note'] ?? null],
            );

            return $ticket->fresh()->load(['user.profile', 'listing.image', 'latestMessage.user.profile']);
        });

        return response()->json([
            'success' => true,
            'data' => $this->ticketPayload($ticket, false),
        ]);
    }

    public function attachment(int $ticketId): BinaryFileResponse|JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);

        if (! $ticket->attachment || ! Storage::disk('local')->exists($ticket->attachment)) {
            return response()->json([
                'success' => false,
                'message' => 'Pièce jointe introuvable.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->file(
            Storage::disk('local')->path($ticket->attachment),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function messageAttachment(int $ticketId, int $messageId): BinaryFileResponse|JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $message = $ticket->messages()->findOrFail($messageId);

        if (! $message->attachment || ! Storage::disk('local')->exists($message->attachment)) {
            return response()->json([
                'success' => false,
                'message' => 'Pièce jointe introuvable.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->file(
            Storage::disk('local')->path($message->attachment),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    private function ticketPayload(SupportTicket $ticket, bool $withMessages): array
    {
        $latest = $ticket->latestMessage;
        return [
            'id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'user_id' => $ticket->user_id,
            'subject' => $ticket->subject,
            'description' => $ticket->description,
            'category' => $ticket->category,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'attachment_url' => $ticket->attachment
                ? url("/api/v1/admin/support/tickets/{$ticket->id}/attachment")
                : null,
            'unread_user_messages_count' => (int) ($ticket->unread_user_messages_count ?? 0),
            'messages_count' => (int) ($ticket->messages_count ?? 0),
            'user' => $ticket->user ? [
                'id' => $ticket->user->id,
                'name' => $ticket->user->profile?->full_name ?: $ticket->user->name,
                'email' => $ticket->user->email,
            ] : null,
            'listing' => $ticket->listing ? [
                'id' => $ticket->listing->id,
                'title' => $ticket->listing->title,
                'neighborhood' => $ticket->listing->neighborhood,
                'photo_url' => $ticket->listing->image?->url,
            ] : null,
            'last_message' => $latest ? $this->messagePayload($latest) : null,
            'messages' => $withMessages
                ? $ticket->messages->map(fn (TicketMessage $message) => $this->messagePayload($message))->values()
                : null,
            'created_at' => $ticket->created_at?->toISOString(),
            'updated_at' => $ticket->updated_at?->toISOString(),
            'last_reply_at' => $ticket->last_reply_at?->toISOString(),
            'resolved_at' => $ticket->resolved_at?->toISOString(),
            'closed_at' => $ticket->closed_at?->toISOString(),
        ];
    }

    private function messagePayload(TicketMessage $message): array
    {
        return [
            'id' => $message->id,
            'ticket_id' => $message->ticket_id,
            'user_id' => $message->user_id,
            'sender_type' => $message->sender_type,
            'sender_name' => $message->user?->profile?->full_name ?: $message->user?->name,
            'message' => $message->message,
            'attachment_url' => $message->attachment
                ? url("/api/v1/admin/support/tickets/{$message->ticket_id}/messages/{$message->id}/attachment")
                : null,
            'is_read' => (bool) $message->is_read,
            'read_at' => $message->read_at?->toISOString(),
            'created_at' => $message->created_at?->toISOString(),
        ];
    }
}
