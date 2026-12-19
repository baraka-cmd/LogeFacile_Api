<?php

namespace App\Services\Support;

use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SupportTicketQueryService
{
    public function stats(): array
    {
        $tickets = SupportTicket::query();

        return [
            'total' => (int) (clone $tickets)->count(),
            'open' => (int) (clone $tickets)->where('status', 'open')->count(),
            'pending' => (int) (clone $tickets)->where('status', 'pending')->count(),
            'in_progress' => (int) (clone $tickets)->where('status', 'in_progress')->count(),
            'waiting_user' => (int) (clone $tickets)->where('status', 'waiting_user')->count(),
            'resolved' => (int) (clone $tickets)->where('status', 'resolved')->count(),
            'closed' => (int) (clone $tickets)->where('status', 'closed')->count(),
            'reopened' => (int) (clone $tickets)->where('status', 'reopened')->count(),
            // Priority is independent from the status lifecycle.
            'urgent' => (int) (clone $tickets)->where('priority', 'urgent')->count(),
            'unassigned' => (int) (clone $tickets)->whereNull('assigned_to')
                ->whereNotIn('status', ['resolved', 'closed'])->count(),
            'unread_user_messages' => (int) TicketMessage::query()
                ->where('sender_type', 'user')
                ->where('is_read', false)
                ->whereHas('ticket')
                ->count(),
        ];
    }

    public function activeAgents(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where('account_status', 'active')
            ->whereHas('roles', fn ($roles) => $roles
                ->where('roles.is_active', true)
                ->whereIn('roles.name', ['admin', 'admin_staff']))
            ->with('profile')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $user->isAdmin() || $user->hasAnyPermission([
                'admin.support.view',
                'admin.support.reply',
                'admin.support.manage',
            ]))
            ->values()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->profile?->full_name ?: $user->name,
                'email' => $user->email,
                'is_active' => $user->canAccessApplication(),
            ]);
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = SupportTicket::query()
            ->with(['user.profile', 'listing.image', 'listing.owner.profile', 'visit.listing', 'visit.tenant.profile', 'visit.owner.profile', 'assignedAgent.profile', 'latestMessage.user.profile'])
            ->withCount([
                'messages',
                'messages as unread_user_messages_count' => fn ($messages) => $messages
                    ->where('sender_type', 'user')
                    ->where('is_read', false),
            ])
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderByDesc('last_reply_at')
            ->orderByDesc('created_at');

        foreach (['status', 'priority', 'category'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (array_key_exists('assigned_to', $filters) && $filters['assigned_to'] !== null) {
            $query->where('assigned_to', $filters['assigned_to']);
        }
        if (filter_var($filters['unassigned_only'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNull('assigned_to');
        }
        if (filter_var($filters['urgent_only'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('priority', 'urgent');
        }
        if (filter_var($filters['unread_only'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereHas('messages', fn ($messages) => $messages
                ->where('sender_type', 'user')
                ->where('is_read', false));
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function (Builder $builder) use ($search) {
                $builder->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('annonce_id', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($users) => $users
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('profile', fn ($profile) => $profile
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")))
                    ->orWhereHas('listing', fn ($listings) => $listings
                        ->where('title', 'like', "%{$search}%"))
                    ->orWhereHas('visit', fn ($visits) => $visits
                        ->where('reference', 'like', "%{$search}%"));
            });
        }

        return $query->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );
    }
}
