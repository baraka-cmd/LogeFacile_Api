<?php

namespace App\Services\Support;

use App\Models\Admin\AdminLog;
use App\Models\Support\SupportTicket;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class SupportTicketWorkflowService
{
    private const TRANSITIONS = [
        'open' => ['in_progress', 'waiting_user', 'pending', 'resolved'],
        'pending' => ['in_progress', 'waiting_user', 'open', 'resolved'],
        'in_progress' => ['waiting_user', 'pending', 'resolved'],
        'waiting_user' => ['in_progress', 'resolved'],
        'resolved' => ['reopened', 'closed'],
        'closed' => ['reopened'],
        'reopened' => ['in_progress', 'waiting_user', 'resolved'],
    ];

    public function assign(User $actor, int $ticketId, ?int $agentId): SupportTicket
    {
        $oldStatus = null;
        $oldAgentId = null;
        $ticket = DB::transaction(function () use ($actor, $ticketId, $agentId, &$oldStatus, &$oldAgentId) {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($ticketId);
            Gate::forUser($actor)->authorize('assign', $ticket);
            abort_if(in_array($ticket->status, ['resolved', 'closed'], true), Response::HTTP_CONFLICT, 'Un ticket résolu ou fermé doit être rouvert avant réaffectation.');

            $agent = $agentId === null ? null : User::query()->findOrFail($agentId);
            if ($agent) {
                abort_unless(
                    $agent->canAccessApplication()
                    && ($agent->isAdmin() || ($agent->hasRole('admin_staff') && $agent->hasAnyPermission([
                        'admin.support.view',
                        'admin.support.reply',
                        'admin.support.manage',
                    ]))),
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    'Le compte sélectionné n’est pas un agent de support actif et autorisé.',
                );
            }

            $oldAgent = $ticket->assigned_to;
            $oldAgentId = $oldAgent;
            $oldStatus = $ticket->status;
            $ticket->forceFill([
                'assigned_to' => $agent?->id,
                'assigned_at' => $agent ? now() : null,
                'status' => $agent && in_array($ticket->status, ['open', 'pending', 'reopened'], true)
                    ? 'in_progress'
                    : $ticket->status,
            ])->save();

            $this->logTicketAction(
                $actor,
                $ticket,
                $oldAgent === null ? 'assign_support_ticket' : 'reassign_support_ticket',
                'Affectation du ticket '.$ticket->ticket_number,
                ['assigned_to' => $oldAgent, 'status' => $oldStatus],
                ['assigned_to' => $agent?->id, 'status' => $ticket->status],
            );

            return $ticket->fresh()->load(['user.profile', 'listing.image', 'listing.owner.profile', 'visit.listing', 'latestMessage.user.profile', 'assignedAgent.profile']);
        });

        if ($oldStatus !== null && $oldStatus !== $ticket->status) {
            try {
                app(NotificationService::class)->notifySupportTicketStatusChanged($ticket, $oldStatus, $ticket->status);
            } catch (\Throwable $notificationException) {
                report($notificationException);
            }
        }

        if ($agentId !== null && $agentId !== $oldAgentId) {
            try {
                app(NotificationService::class)->notifySupportTicketAssigned($ticket, User::query()->findOrFail($agentId));
            } catch (\Throwable $notificationException) {
                report($notificationException);
            }
        }

        return $ticket;
    }

    public function updatePriority(User $actor, int $ticketId, string $priority, ?string $reason): SupportTicket
    {
        return DB::transaction(function () use ($actor, $ticketId, $priority, $reason) {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($ticketId);
            Gate::forUser($actor)->authorize('changePriority', $ticket);
            if ($ticket->category === 'fraud_suspicion' && $priority !== 'urgent') {
                abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Un signalement de fraude doit conserver la priorité urgente.');
            }

            $oldPriority = $ticket->priority;
            $ticket->forceFill(['priority' => $priority])->save();

            $this->logTicketAction(
                $actor,
                $ticket,
                'change_support_ticket_priority',
                'Modification de priorité du ticket '.$ticket->ticket_number,
                ['priority' => $oldPriority],
                ['priority' => $priority, 'reason' => $reason],
            );

            return $ticket->fresh()->load(['user.profile', 'listing.image', 'visit.listing', 'latestMessage.user.profile', 'assignedAgent.profile']);
        });
    }

    public function updateStatus(User $actor, int $ticketId, string $newStatus, ?string $reason): SupportTicket
    {
        $oldStatus = null;
        $ticket = DB::transaction(function () use ($actor, $ticketId, $newStatus, $reason, &$oldStatus) {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($ticketId);
            Gate::forUser($actor)->authorize('changeStatus', [$ticket, $newStatus]);
            $oldStatus = $ticket->status;

            if ($oldStatus === $newStatus) {
                return $ticket->load(['user.profile', 'listing.image', 'visit.listing', 'latestMessage.user.profile', 'assignedAgent.profile']);
            }

            abort_unless(
                in_array($newStatus, self::TRANSITIONS[$oldStatus] ?? [], true),
                Response::HTTP_CONFLICT,
                'Transition de statut non autorisée.',
            );

            if ($newStatus === 'reopened') {
                abort_if(blank($reason), Response::HTTP_UNPROCESSABLE_ENTITY, 'Un motif est obligatoire pour rouvrir un ticket.');
            }

            $ticket->forceFill([
                'status' => $newStatus,
                'resolved_at' => $newStatus === 'resolved' ? now() : (
                    in_array($newStatus, ['reopened', 'in_progress', 'waiting_user', 'open', 'pending'], true)
                        ? null
                        : $ticket->resolved_at
                ),
                'closed_at' => $newStatus === 'closed' ? now() : (
                    $newStatus === 'reopened' ? null : $ticket->closed_at
                ),
            ])->save();

            $this->logTicketAction(
                $actor,
                $ticket,
                'change_support_ticket_status',
                'Changement du statut du ticket '.$ticket->ticket_number,
                ['status' => $oldStatus],
                ['status' => $newStatus, 'reason' => $reason],
            );

            return $ticket->fresh()->load(['user.profile', 'listing.image', 'visit.listing', 'latestMessage.user.profile', 'assignedAgent.profile']);
        });

        if ($oldStatus !== null && $oldStatus !== $ticket->status) {
            try {
                app(NotificationService::class)->notifySupportTicketStatusChanged($ticket, $oldStatus, $ticket->status);
            } catch (\Throwable $notificationException) {
                report($notificationException);
            }
        }

        return $ticket;
    }

    private function logTicketAction(
        User $actor,
        SupportTicket $ticket,
        string $action,
        string $description,
        ?array $oldData,
        ?array $newData,
    ): void {
        $log = AdminLog::log($actor, $action, 'support', $description, $oldData, $newData);
        $log->forceFill([
            'target_type' => SupportTicket::class,
            'target_id' => $ticket->id,
        ])->save();
    }
}
