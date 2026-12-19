<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitDisputeEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['dispute_id', 'actor_id', 'event_type', 'old_values', 'new_values', 'reason', 'created_at'];
    protected $casts = ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];

    public function dispute(): BelongsTo { return $this->belongsTo(VisitDispute::class, 'dispute_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}