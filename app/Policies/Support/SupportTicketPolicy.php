<?php

namespace App\Policies\Support;

use App\Models\Support\SupportTicket;
use App\Models\User;

class SupportTicketPolicy
{
    public function view(User $user, SupportTicket $ticket): bool
    {
        return $this->allows($user, 'admin.support.view');
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket) && $this->allows($user, 'admin.support.reply');
    }

    public function assign(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && ($this->allows($user, 'admin.support.assign')
                || $this->allows($user, 'admin.support.manage'));
    }

    public function changePriority(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && ($this->allows($user, 'admin.support.change_priority')
                || $this->allows($user, 'admin.support.manage'));
    }

    public function changeStatus(User $user, SupportTicket $ticket, ?string $status = null): bool
    {
        $permission = match ($status) {
            'resolved' => 'admin.support.resolve',
            'closed' => 'admin.support.close',
            'reopened' => 'admin.support.reopen',
            default => 'admin.support.change_status',
        };

        return $this->view($user, $ticket)
            && ($this->allows($user, $permission) || $this->allows($user, 'admin.support.manage'));
    }

    public function viewAttachments(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && ($this->allows($user, 'admin.support.view_attachments')
                || $this->allows($user, 'admin.support.manage'));
    }

    public function viewSensitiveData(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && ($user->isAdmin()
                || ($user->hasRole('admin_staff') && $user->hasPermission('admin.support.view_sensitive_data')));
    }

    private function allows(User $user, string $permission): bool
    {
        return $user->isAdmin()
            || ($user->hasRole('admin_staff') && $user->hasPermission($permission));
    }
}
