<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitDisputeMessage extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'dispute_id', 'sender_id', 'recipient_id', 'response_to_message_id',
        'message_type', 'visibility', 'body', 'response_due_at', 'responded_at', 'created_at',
    ];

    protected $casts = ['response_due_at' => 'datetime', 'responded_at' => 'datetime', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (self $message): void {
            $dirty = array_keys($message->getDirty());
            if (array_diff($dirty, ['responded_at'])) {
                throw new \\LogicException('Le contenu et les destinataires des messages de contestation sont immuables.');
            }

            if ($message->getOriginal('responded_at') !== null && $message->isDirty('responded_at')) {
                throw new \\LogicException('Une réponse enregistrée ne peut pas être réécrite.');
            }
        });

        static::deleting(function (): never {
            throw new \\LogicException('Les messages de contestation ne peuvent pas être supprimés.');
        });
    }

    public function dispute(): BelongsTo { return $this->belongsTo(VisitDispute::class, 'dispute_id'); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sender_id'); }
    public function recipient(): BelongsTo { return $this->belongsTo(User::class, 'recipient_id'); }
    public function responseTo(): BelongsTo { return $this->belongsTo(self::class, 'response_to_message_id'); }
}