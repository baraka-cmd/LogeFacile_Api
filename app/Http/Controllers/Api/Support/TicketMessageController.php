<?php

namespace App\Http\Controllers\Api\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Support\TicketMessageRequest;
use App\Http\Resources\Api\Support\TicketMessageResource;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TicketMessageController extends Controller
{
    public function attachment(int $ticketId, int $messageId): BinaryFileResponse|JsonResponse
    {
        $ticket = SupportTicket::forUser(Auth::id())->findOrFail($ticketId);
        $message = $ticket->messages()->findOrFail($messageId);

        if (!$message->attachment || !Storage::disk('local')->exists($message->attachment)) {
            return response()->json([
                'success' => false,
                'message' => 'Pièce jointe introuvable.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->file(
            Storage::disk('local')->path($message->attachment),
            [
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
    /**
     * Afficher les messages d'un ticket.
     *
     * @param int $ticketId
     * @return JsonResponse
     */
    public function index(int $ticketId): JsonResponse
    {
        try {
            // Vérifier que le ticket appartient à l'utilisateur
            $ticket = SupportTicket::forUser(Auth::id())->findOrFail($ticketId);

            $messages = $ticket->messages()
                ->with('user')
                ->orderBy('created_at', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Messages récupérés avec succès',
                'data' => TicketMessageResource::collection($messages),
            ], 200);

        } catch (\Exception $e) {
            Log::error('TicketMessageController::index', ['error' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Ticket introuvable',
            ], 404);
        }
    }

    /**
     * Envoyer un nouveau message dans un ticket.
     *
     * @param TicketMessageRequest $request
     * @param int $ticketId
     * @return JsonResponse
     */
    public function store(TicketMessageRequest $request, int $ticketId): JsonResponse
    {
        $attachmentPath = null;
        try {
            // Vérifier que le ticket appartient à l'utilisateur
            $ticket = SupportTicket::forUser(Auth::id())->findOrFail($ticketId);

            // Vérifier que le ticket n'est pas fermé
            if ($ticket->isClosed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ce ticket est fermé. Vous ne pouvez plus envoyer de messages.',
                ], 422);
            }

            if ($request->hasFile('attachment')) {
                $attachment = $request->file('attachment');
                $attachmentPath = $attachment->storeAs(
                    'support/messages',
                    Str::uuid().'.'.$attachment->extension(),
                    'local',
                );
            }

            $message = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => Auth::id(),
                'message' => $request->message,
                'attachment' => $attachmentPath,
                'sender_type' => 'user',
                'is_read' => false,
            ]);

            // Une réponse du demandeur remet le ticket dans la file du support.
            if ($ticket->isResolved()) {
                $ticket->markAsReopened();
            } elseif ($ticket->isPending()) {
                $ticket->markAsOpen();
            }
            $ticket->forceFill(['last_reply_at' => now()])->save();

            return response()->json([
                'success' => true,
                'message' => 'Message envoyé avec succès',
                'data' => new TicketMessageResource($message),
            ], 201);

        } catch (\Exception $e) {
            Log::error('TicketMessageController::store', ['error' => $e]);
            if ($attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'envoi du message',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}