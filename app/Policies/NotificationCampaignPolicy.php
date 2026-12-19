<?php

namespace App\Policies;

use App\Models\Support\NotificationCampaign;
use App\Models\User;

class NotificationCampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin()
            || $user->hasPermission('admin.notifications.campaigns.view')
            || $user->hasPermission('admin.notifications.campaigns.manage')
            || $user->hasPermission('admin.notifications.broadcast')
            || $user->hasPermission('admin.notifications.manage');
    }

    public function view(User $user, NotificationCampaign $campaign): bool
    {
        return $this->viewAny($user);
    }

    public function preview(User $user, NotificationCampaign $campaign): bool
    {
        return $user->isAdmin()
            || $user->hasPermission('admin.notifications.campaigns.preview')
            || $user->hasPermission('admin.notifications.campaigns.manage')
            || $user->hasPermission('admin.notifications.broadcast')
            || $user->hasPermission('admin.notifications.manage');
    }

    public function manage(User $user): bool
    {
        return $user->isAdmin()
            || $user->hasPermission('admin.notifications.campaigns.manage')
            || $user->hasPermission('admin.notifications.manage');
    }

    public function viewRecipients(User $user, NotificationCampaign $campaign): bool
    {
        return $user->isAdmin()
            || $user->hasPermission('admin.notifications.campaigns.view_recipients')
            || $user->hasPermission('admin.notifications.campaigns.manage')
            || $user->hasPermission('admin.notifications.broadcast')
            || $user->hasPermission('admin.notifications.manage');
    }

    public function broadcast(User $user): bool
    {
        return $user->isAdmin()
            || $user->hasPermission('admin.notifications.broadcast');
    }
}
