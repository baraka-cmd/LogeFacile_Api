<?php

namespace App\\Models\\OwnerVerification;

use App\\Models\\User;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class OwnerVerificationRequest extends Model
{
    protected $fillable = [
        'verification_case_id', 'document_id', 'requested_by', 'category', 'reason',
        'expected_action', 'status', 'due_at', 'response_note', 'responded_at',
    ];

    protected $casts = [
        'due_at' => 'datetime',
        'responded_at' => 'datetime',
    ];

    public function verificationCase(): BelongsTo
    {
        return $this->belongsTo(OwnerVerificationCase::class, 'verification_case_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(OwnerVerificationDocument::class, 'document_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
