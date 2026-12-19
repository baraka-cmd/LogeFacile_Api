<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitDisputeEvidence extends Model
{
    protected $table = 'visit_dispute_evidences';

    public $timestamps = false;

    protected $fillable = [
        'dispute_id', 'submitted_by', 'request_message_id', 'storage_disk', 'storage_path',
        'original_name', 'mime_type', 'size', 'created_at',
    ];

    protected $casts = ['size' => 'integer', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new \\LogicException('Les métadonnées des preuves de contestation sont immuables.');
        });

        static::deleting(function (): never {
            throw new \\LogicException('Les preuves de contestation ne peuvent pas être supprimées.');
        });
    }

    public function dispute(): BelongsTo { return $this->belongsTo(VisitDispute::class, 'dispute_id'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function requestMessage(): BelongsTo { return $this->belongsTo(VisitDisputeMessage::class, 'request_message_id'); }
}