<?php

namespace App\Services\Support;

use App\Models\Admin\AdminLog;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class SupportTicketMessageService
{
    public function replyAsAgent(
        User $actor,
        int $ticketId,
        string $message,
        ?string $attachmentPath = null,
    ): TicketMessage {
        return DB::transaction(function () use ($actor, $ticketId, $message, $attachmentPath) {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($ticketId);
            Gate::forUser($actor)->authorize('reply', $ticket);

            abort_if(
                in_array($ticket->status, ['closed', 'resolved'], true),
                Response::HTTP_CONFLICT,
                'Un ticket fermé ou résolu doit être rouvert avant une nouvelle réponse.',
            );

            $messageModel = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => $actor->id,
                'message' => $message,
                'attachment' => $attachmentPath,
                'sender_type' => 'admin',
                'is_read' => false,
            ]);

            $oldStatus = $ticket->status;
            $ticket->forceFill([
                'status' => 'waiting_user',
                'last_reply_at' => now(),
            ])->save();

            $log = AdminLog::log(
                $actor,
                'reply_support_ticket',
                'support',
                'Réponse au ticket '.$ticket->ticket_number,
                ['status' => $oldStatus],
                ['status' => 'waiting_user', 'message_id' => $messageModel->id],
            );
            $log->forceFill([
                'target_type' => SupportTicket::class,
                'target_id' => $ticket->id,
            ])->save();

            return $messageModel->load('user.profile');
        });
    }
}
