<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\User;

class AdminDashboardService
{
    public function dashboard(): array
    {
        $publishedListings = Listing::query()
            ->where('status', 'published')
            ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated']);
        $availableListings = (clone $publishedListings)
            ->where('availability_status', 'available');

        return [
            'total_utilisateurs' => User::query()->count(),
            'total_proprietaires' => User::query()
                ->whereHas('roles', fn ($query) => $query->whereIn('name', ['owner', 'seller']))
                ->count(),
            'total_locataires' => User::query()
                ->whereHas('roles', fn ($query) => $query->whereIn('name', ['tenant', 'client']))
                ->count(),
            'total_annonces' => Listing::query()->count(),
            'annonces_publiees' => (clone $publishedListings)->count(),
            'logements_disponibles' => (clone $availableListings)->count(),
            'logements_loues' => Listing::query()
                ->where('availability_status', 'rented')
                ->count(),
            'annonces_retirees' => Listing::query()
                ->where('moderation_status', 'removed')
                ->count(),
        ];
    }
}
