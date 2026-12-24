<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'owner_id',
        'last_message_id',
        'last_message_at',
        'context_listing_id',
        'context_visit_id',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_message_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contextListing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'context_listing_id');
    }

    public function contextVisit(): BelongsTo
    {
        return $this->belongsTo(Visit::class, 'context_visit_id');
    }

    public function otherParticipant(int $userId): ?User
    {
        if ($this->tenant_id === $userId) {
            return $this->relationLoaded('owner') ? $this->owner : $this->owner()->first();
        }

        if ($this->owner_id === $userId) {
            return $this->relationLoaded('tenant') ? $this->tenant : $this->tenant()->first();
        }

        return null;
    }
}
