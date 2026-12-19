<?php

namespace App\\Models\\OwnerVerification;

use App\\Models\\User;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class OwnerVerificationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'verification_case_id', 'actor_id', 'event_type', 'from_status',
        'to_status', 'reason', 'metadata', 'ip_address', 'user_agent', 'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    public function verificationCase(): BelongsTo
    {
        return $this->belongsTo(OwnerVerificationCase::class, 'verification_case_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
