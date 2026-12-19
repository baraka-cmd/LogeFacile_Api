<?php

namespace App\\Models\\OwnerVerification;

use App\\Models\\User;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class OwnerVerificationCase extends Model
{
    public const STATUSES = [
        'draft', 'submitted', 'under_review', 'correction_required',
        'resubmitted', 'approved', 'rejected', 'withdrawn',
    ];

    protected $fillable = [
        'owner_id', 'reference', 'representation_type', 'status',
        'identity_status', 'authority_status', 'assigned_to',
        'submitted_at', 'review_started_at', 'decided_at', 'decision_reason',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'review_started_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(OwnerVerificationDocument::class, 'verification_case_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(OwnerVerificationRequest::class, 'verification_case_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OwnerVerificationEvent::class, 'verification_case_id');
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['approved', 'rejected', 'withdrawn'], true);
    }
}
