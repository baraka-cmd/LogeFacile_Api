<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisitDispute extends Model
{
    public const STATUSES = [
        'open', 'under_review', 'awaiting_response', 'awaiting_evidence',
        'resolved', 'dismissed', 'escalated',
    ];

    public const CATEGORIES = [
        'completion_contested', 'no_show_contested', 'cancellation_contested',
        'reschedule_contested', 'abusive_behavior', 'other',
    ];

    public const RESOLUTIONS = [
        'substantiated', 'unsubstantiated', 'insufficient_evidence',
        'responsibility_undetermined',
    ];

    protected $fillable = [
        'visit_id', 'opened_by', 'subject_type', 'subject_user_id', 'category',
        'description', 'status', 'assigned_to', 'resolution_type',
        'resolution_reason', 'resolved_by', 'resolved_at', 'escalated_to',
        'contested_event_ids',
    ];

    protected $casts = [
        'contested_event_ids' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function visit(): BelongsTo { return $this->belongsTo(Visit::class); }
    public function opener(): BelongsTo { return $this->belongsTo(User::class, 'opened_by'); }
    public function subject(): BelongsTo { return $this->belongsTo(User::class, 'subject_user_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function resolver(): BelongsTo { return $this->belongsTo(User::class, 'resolved_by'); }
    public function escalatedTo(): BelongsTo { return $this->belongsTo(User::class, 'escalated_to'); }
    public function messages(): HasMany { return $this->hasMany(VisitDisputeMessage::class, 'dispute_id')->orderBy('created_at'); }
    public function evidences(): HasMany { return $this->hasMany(VisitDisputeEvidence::class, 'dispute_id')->orderBy('created_at'); }
    public function events(): HasMany { return $this->hasMany(VisitDisputeEvent::class, 'dispute_id')->orderBy('created_at'); }
}