<?php

namespace App\Support;

use App\Models\User;

/**
 * Source unique des préférences de notifications configurables.
 *
 * Les alertes de sécurité et les messages indispensables ne figurent pas
 * dans ce registre : ils ne peuvent donc pas être désactivés par l'utilisateur.
 */
final class NotificationPreferenceRegistry
{
    /**
     * @return list<string>
     */
    public static function keysFor(User $user): array
    {
        $keys = ['platform_announcements'];

        if ($user->isTenant()) {
            $keys = [...$keys, 'favorite_availability', 'visit_updates', 'messages'];
        }

        if ($user->isOwner() || $user->isSeller()) {
            $keys = [...$keys, 'listing_updates', 'visit_requests', 'visit_updates', 'messages'];
        }

        return array_values(array_unique($keys));
    }
}
