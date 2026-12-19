<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Support\AssignSupportTicketRequest;
use App\Http\Requests\Api\Admin\Support\ReplyToSupportTicketRequest;
use App\Http\Requests\Api\Admin\Support\UpdateSupportTicketPriorityRequest;
use App\Http\Requests\Api\Admin\Support\UpdateSupportTicketStatusRequest;
use App\Models\Admin\AdminLog;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use App\Services\Support\SupportTicketWorkflowService;
use App\Services\Support\SupportTicketMessageService;
use App\Services\Support\SupportTicketQueryService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class AdminSupportController extends Controller
{
    public function stats(SupportTicketQueryService $queries): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $queries->stats(),
        ]);
    }

    public function agents(SupportTicketQueryService $queries): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $queries->activeAgents(),
        ]);
    }

    public function index(Request $request, SupportTicketQueryService $queries): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:open,pending,in_progress,waiting_user,resolved,closed,reopened'],
            'priority' => ['nullable', 'string', 'in:low,medium,high,urgent'],
            'category' => ['nullable', 'string', 'in:listing_problem,fraud_suspicion,owner_problem,account_problem,favorite_problem,visit_problem,technical_problem,other,order,payment,delivery,product,account,technical'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'unassigned_only' => ['nullable', 'boolean'],
            'urgent_only' => ['nullable', 'boolean'],
            'unread_only' => ['nullable', 'boolean'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $tickets = $queries->paginate($filters);

        return response()->json([
            'success' => true,
            'data' => $tickets->getCollection()->map(fn (SupportTicket $ticket) => $this->ticketPayload($ticket, false)),
            'pagination' => [
                'total' => $tickets->total(),
                'per_page' => $tickets->perPage(),
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'has_more' => $tickets->hasMorePages(),
            ],
        ]);
    }

    public function show(Request $request, int $ticketId): JsonResponse
    {
        $ticket = SupportTicket::query()
            ->with(['user.profile', 'listing.image', 'listing.owner.profile', 'visit.listing', 'visit.tenant.profile', 'visit.owner.profile', 'assignedAgent.profile', 'messages.user.profile'])
            ->withCount('messages')
            ->findOrFail($ticketId);
        Gate::forUser($request->user())->authorize('view', $ticket);

        DB::transaction(function () use ($ticket) {
            $ticket->messages()
                ->where('sender_type', 'user')
                ->where('is_read', false)
                ->update(['is_read' => true, 'read_at' => now()]);
        });

        // The messages relation was eager-loaded before the bulk update.
        // Reload it so the response reflects the newly persisted read state.
        $ticket->unsetRelation('messages');
        $ticket->load('messages.user.profile');

        if ($request->user()->can('viewSensitiveData', $ticket)) {
            $this->logTicketAction(
                $request->user(),
                $ticket,
                'view_sensitive_support_ticket_data',
                'Consultation des coordonnées du demandeur du ticket '.$ticket->ticket_number,
                null,
                ['ticket_id' => $ticket->id],
            );
        }

        $ticket->loadCount([
            'messages as unread_user_messages_count' => fn ($messages) => $messages
                ->where('sender_type', 'user')
                ->where('is_read', false),
        ]);

        $payload = $this->ticketPayload($ticket, true);
        $payload['events'] = AdminLog::query()
            ->where('module', 'support')
            ->where('target_type', SupportTicket::class)
            ->where('target_id', $ticket->id)
            ->with('user.profile')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (AdminLog $event) => $this->eventPayload($event))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $payload,
        ]);
    }

    public function reply(
        ReplyToSupportTicketRequest $request,
        int $ticketId,
        SupportTicketMessageService $messages,
    ): JsonResponse {
        $data = $request->validated();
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
            $message = $messages->replyAsAgent(
                $request->user(),
                $ticketId,
                $data['message'],
                $storedPath,
            );

            try {
                app(NotificationService::class)->notifySupportTicketReply($message);
            } catch (\Throwable $notificationException) {
                report($notificationException);
            }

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

    public function assign(AssignSupportTicketRequest $request, int $ticketId, SupportTicketWorkflowService $workflow): JsonResponse
    {
        $ticket = $workflow->assign(
            $request->user(),
            $ticketId,
            $request->validated('assigned_to'),
        );

        return response()->json(['success' => true, 'data' => $this->ticketPayload($ticket, false)]);
    }

    public function updatePriority(UpdateSupportTicketPriorityRequest $request, int $ticketId, SupportTicketWorkflowService $workflow): JsonResponse
    {
        $data = $request->validated();
        $ticket = $workflow->updatePriority(
            $request->user(),
            $ticketId,
            $data['priority'],
            $data['reason'] ?? null,
        );

        return response()->json(['success' => true, 'data' => $this->ticketPayload($ticket, false)]);
    }

    public function updateStatus(UpdateSupportTicketStatusRequest $request, int $ticketId, SupportTicketWorkflowService $workflow): JsonResponse
    {
        $data = $request->validated();
        $ticket = $workflow->updateStatus(
            $request->user(),
            $ticketId,
            $data['status'],
            $data['note'] ?? null,
        );

        return response()->json(['success' => true, 'data' => $this->ticketPayload($ticket, false)]);
    }

    public function attachment(int $ticketId): BinaryFileResponse|JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);
        Gate::forUser(auth()->user())->authorize('viewAttachments', $ticket);
        if (! $ticket->attachment || ! Storage::disk('local')->exists($ticket->attachment)) {
            return response()->json(['success' => false, 'message' => 'Pièce jointe introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $this->logTicketAction(
            auth()->user(),
            $ticket,
            'view_support_ticket_attachment',
            'Consultation de la pièce jointe initiale du ticket '.$ticket->ticket_number,
            null,
            ['attachment_kind' => 'ticket_initial'],
        );

        return response()->file(Storage::disk('local')->path($ticket->attachment), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function messageAttachment(int $ticketId, int $messageId): BinaryFileResponse|JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);
        Gate::forUser(auth()->user())->authorize('viewAttachments', $ticket);
        $message = $ticket->messages()->findOrFail($messageId);

        if (! $message->attachment || ! Storage::disk('local')->exists($message->attachment)) {
            return response()->json(['success' => false, 'message' => 'Pièce jointe introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $this->logTicketAction(
            auth()->user(),
            $ticket,
            'view_support_ticket_attachment',
            'Consultation d’une pièce jointe du ticket '.$ticket->ticket_number,
            null,
            ['attachment_kind' => 'message', 'message_id' => $message->id],
        );

        return response()->file(Storage::disk('local')->path($message->attachment), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    private function ticketPayload(SupportTicket $ticket, bool $withMessages): array
    {
        $latest = $ticket->latestMessage;
        $user = $ticket->user;
        $canViewSensitive = auth()->user()?->can('viewSensitiveData', $ticket) ?? false;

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
            'unread_user_messages_count' => (int) ($ticket->unread_user_messages_count ?? 0),
            'messages_count' => (int) ($ticket->messages_count ?? 0),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->profile?->full_name ?: $user->name,
                'account_type' => $user->isOwner() ? 'owner' : ($user->isTenant() ? 'tenant' : 'other'),
                'email' => $canViewSensitive ? $user->email : null,
                'phone' => $canViewSensitive ? $user->profile?->phone : null,
                'account_status' => $user->account_status,
                'is_active' => (bool) $user->is_active,
            ] : null,
            'listing' => $ticket->listing ? [
                'id' => $ticket->listing->id,
                'title' => $ticket->listing->title,
                'neighborhood' => $ticket->listing->neighborhood,
                'status' => $ticket->listing->status,
                'moderation_status' => $ticket->listing->moderation_status,
                'photo_url' => $ticket->listing->image?->url,
                'owner' => $ticket->listing->owner ? [
                    'id' => $ticket->listing->owner->id,
                    'name' => $ticket->listing->owner->profile?->full_name ?: $ticket->listing->owner->name,
                    'account_type' => 'owner',
                ] : null,
            ] : null,
            'visit' => $ticket->visit ? [
                'id' => $ticket->visit->id,
                'reference' => $ticket->visit->reference,
                'status' => $ticket->visit->status,
                'scheduled_at' => $ticket->visit->scheduled_at?->toISOString(),
                'listing' => $ticket->visit->listing ? [
                    'id' => $ticket->visit->listing->id,
                    'title' => $ticket->visit->listing->title,
                ] : null,
            ] : null,
            'assigned_agent' => $ticket->assignedAgent ? [
                'id' => $ticket->assignedAgent->id,
                'name' => $ticket->assignedAgent->profile?->full_name ?: $ticket->assignedAgent->name,
            ] : null,
            'assigned_at' => $ticket->assigned_at?->toISOString(),
            'last_message' => $latest ? $this->messagePayload($latest) : null,
            'messages' => $withMessages
                ? $ticket->messages->sortBy(fn (TicketMessage $message) => [$message->created_at?->getTimestamp(), $message->id])
                    ->values()->map(fn (TicketMessage $message) => $this->messagePayload($message))
                : null,
            'created_at' => $ticket->created_at?->toISOString(),
            'updated_at' => $ticket->updated_at?->toISOString(),
            'last_reply_at' => $ticket->last_reply_at?->toISOString(),
            'last_activity_at' => ($latest?->created_at ?? $ticket->last_reply_at ?? $ticket->created_at)?->toISOString(),
            'resolved_at' => $ticket->resolved_at?->toISOString(),
            'closed_at' => $ticket->closed_at?->toISOString(),
        ];
    }

    private function logTicketAction(
        User $actor,
        SupportTicket $ticket,
        string $action,
        string $description,
        ?array $oldData,
        ?array $newData,
    ): void {
        $log = AdminLog::log($actor, $action, 'support', $description, $oldData, $newData);
        $log->forceFill([
            'target_type' => SupportTicket::class,
            'target_id' => $ticket->id,
        ])->save();
    }

    private function eventPayload(AdminLog $event): array
    {
        return [
            'id' => $event->id,
            'action' => $event->action,
            'description' => $event->description,
            'actor' => $event->user?->profile?->full_name ?: $event->user?->name,
            'old_data' => $event->old_data,
            'new_data' => $event->new_data,
            'created_at' => $event->created_at?->toISOString(),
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
