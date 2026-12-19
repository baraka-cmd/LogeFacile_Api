<?php

namespace App\Models\Support;

use App\Models\User;
use App\Models\Order\Order;
use App\Models\Listing;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'ticket_number',
        'user_id',
        'order_id',
        'annonce_id',
        'visit_id',
        'subject',
        'description',
        'attachment',
        'category',
        'status',
        'priority',
        'assigned_to',
        'assigned_at',
        'resolved_at',
        'closed_at',
        'last_reply_at',
        'satisfaction_rating',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'last_reply_at' => 'datetime',
        'satisfaction_rating' => 'integer',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (SupportTicket $ticket) {
            if (empty($ticket->ticket_number)) {
                $ticket->ticket_number = self::generateTicketNumber();
            }
        });
    }

    public static function generateTicketNumber(): string
    {
        $date = now()->format('Ymd');
        $ticketNumber = 'SUP-'.$date.'-'.Str::upper(Str::random(6));

        while (self::where('ticket_number', $ticketNumber)->exists()) {
            $ticketNumber = 'SUP-'.$date.'-'.Str::upper(Str::random(6));
        }

        return $ticketNumber;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'annonce_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class, 'visit_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(TicketMessage::class, 'ticket_id')->latestOfMany();
    }

    public function scopeOpen($query) { return $query->where('status', 'open'); }
    public function scopePending($query) { return $query->where('status', 'pending'); }
    public function scopeResolved($query) { return $query->where('status', 'resolved'); }
    public function scopeClosed($query) { return $query->where('status', 'closed'); }
    public function scopeReopened($query) { return $query->where('status', 'reopened'); }
    public function scopeByCategory($query, string $category) { return $query->where('category', $category); }
    public function scopeByPriority($query, string $priority) { return $query->where('priority', $priority); }
    public function scopeForUser($query, int $userId) { return $query->where('user_id', $userId); }

    public function markAsOpen(): void
    {
        $this->forceFill(['status' => 'open', 'resolved_at' => null, 'closed_at' => null])->save();
    }

    public function markAsPending(): void
    {
        $this->forceFill(['status' => 'pending', 'resolved_at' => null, 'closed_at' => null])->save();
    }

    public function markAsResolved(): void
    {
        $this->forceFill(['status' => 'resolved', 'resolved_at' => now(), 'closed_at' => null])->save();
    }

    public function markAsClosed(): void
    {
        $this->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
    }

    public function markAsReopened(): void
    {
        $this->forceFill(['status' => 'reopened', 'resolved_at' => null, 'closed_at' => null])->save();
    }

    public function isOpen(): bool { return $this->status === 'open'; }
    public function isPending(): bool { return $this->status === 'pending'; }
    public function isResolved(): bool { return $this->status === 'resolved'; }
    public function isClosed(): bool { return $this->status === 'closed'; }
    public function isReopened(): bool { return $this->status === 'reopened'; }

    public function getUnreadMessagesCountAttribute(): int
    {
        return $this->messages()->where('is_read', false)->where('sender_type', 'admin')->count();
    }

    public function getLastMessageAttribute(): ?TicketMessage
    {
        return $this->messages()->latest()->first();
    }
}
