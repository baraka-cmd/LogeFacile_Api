<?php

namespace App\Services\Messaging;

use App\Mail\UserContactMail;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class ContactEmailService
{
    public function queue(
        Conversation $conversation,
        User $sender,
        array $data,
    ): void {
        $recipient = $conversation->otherParticipant($sender->id);
        if (! $recipient || ! $recipient->email_verified_at || blank($recipient->email)) {
            throw ValidationException::withMessages([
                'recipient' => ['Aucune adresse e-mail vérifiée n’est disponible pour ce contact.'],
            ]);
        }

        Mail::to($recipient->email)->queue(new UserContactMail(
            senderName: $sender->profile?->full_name ?: $sender->name,
            senderEmail: $sender->email_verified_at ? $sender->email : '',
            subjectLine: $data['subject'],
            bodyText: $data['body'],
        ));
    }
}
