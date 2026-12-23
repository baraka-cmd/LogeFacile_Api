<?php

namespace App\Policies;

use App\Models\Backup;
use App\Models\User;

class BackupPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allowed($user, 'admin.backups.view');
    }

    public function view(User $user, Backup $backup): bool
    {
        return $this->allowed($user, 'admin.backups.view');
    }

    public function create(User $user): bool
    {
        return $this->allowed($user, 'admin.backups.create');
    }

    public function download(User $user, Backup $backup): bool
    {
        return $this->allowed($user, 'admin.backups.download');
    }

    public function verify(User $user, Backup $backup): bool
    {
        return $this->allowed($user, 'admin.backups.verify');
    }

    public function delete(User $user, Backup $backup): bool
    {
        return $this->allowed($user, 'admin.backups.delete');
    }

    public function restore(User $user, Backup $backup): bool
    {
        return $this->allowed($user, 'admin.backups.restore');
    }

    public function manageSchedule(User $user): bool
    {
        return $this->allowed($user, 'admin.backups.manage_schedule');
    }

    private function allowed(User $user, string $permission): bool
    {
        return $user->isAdmin() || $user->hasPermission($permission);
    }
}
