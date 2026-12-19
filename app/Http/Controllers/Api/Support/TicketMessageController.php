<?php

namespace App\Http\Controllers\Api\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Support\TicketMessageRequest;
use App\Http\Resources\Api\Support\TicketMessageResource;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class TicketMessageController extends Controller
{
    public function attachment(int $ticketId, int $messageId): BinaryFileResponse|JsonResponse
    {
        $ticket = SupportTicket::forUser(Auth::id())->findOrFail($ticketId);
        $message = $ticket->messages()->findOrFail($messageId);

        if (! $message->attachment || ! Storage::disk('local')->exists($message->attachment)) {
            return response()->json(['success' => false, 'message' => 'Pièce jointe introuvable.'], Response::HTTP_NOT_FOUND);
        }

        return response()->file(Storage::disk('local')->path($message->attachment), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function index(int $ticketId): JsonResponse
    {
        try {
            $ticket = SupportTicket::forUser(Auth::id())->findOrFail($ticketId);
            $messages = $ticket->messages()->with('user')->orderBy('created_at')->orderBy('id')->get();

            return response()->json([
                'success' => true,
                'message' => 'Messages récupérés avec succès',
                'data' => TicketMessageResource::collection($messages),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json(['success' => false, 'message' => 'Ticket introuvable'], Response::HTTP_NOT_FOUND);
        }
    }

    public function store(TicketMessageRequest $request, int $ticketId): JsonResponse
    {
        $attachmentPath = null;

        try {
            $message = DB::transaction(function () use ($request, $ticketId, &$attachmentPath) {
                $ticket = SupportTicket::query()
                    ->whereKey($ticketId)
                    ->where('user_id', Auth::id())
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_if($ticket->isClosed(), Response::HTTP_CONFLICT, 'Ce ticket est fermé. Vous ne pouvez plus envoyer de messages.');

                if ($request->hasFile('attachment')) {
                    $file = $request->file('attachment');
                    $attachmentPath = $file->storeAs(
                        'support/messages',
                        Str::uuid().'.'.$file->extension(),
                        'local',
                    );
                }

                $message = TicketMessage::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => Auth::id(),
                    'message' => $request->validated('message'),
                    'attachment' => $attachmentPath,
                    'sender_type' => 'user',
                    'is_read' => false,
                ]);

                $nextStatus = match ($ticket->status) {
                    'resolved' => 'reopened',
                    'waiting_user' => 'in_progress',
                    'pending' => 'open',
                    default => $ticket->status,
                };

                $ticket->forceFill([
                    'status' => $nextStatus,
                    'last_reply_at' => now(),
                    'resolved_at' => $nextStatus === 'reopened' ? null : $ticket->resolved_at,
                    'closed_at' => $nextStatus === 'reopened' ? null : $ticket->closed_at,
                ])->save();

                return $message->load('user.profile');
            });

            try {
                app(NotificationService::class)->notifySupportTicketRequesterReply($message);
            } catch (\\Throwable $notificationException) {
                report($notificationException);
            }

            return response()->json([
                'success' => true,
                'message' => 'Message envoyé avec succès',
                'data' => new TicketMessageResource($message),
            ], Response::HTTP_CREATED);
        } catch (\Throwable $exception) {
            if ($attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }

            if ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                return response()->json(['success' => false, 'message' => 'Ticket introuvable'], Response::HTTP_NOT_FOUND);
            }

            throw $exception;
        }
    }
}
