<?php

namespace App\\Services\\Admin;

use App\\Models\\ListingReview;
use App\\Models\\ListingReviewReport;
use App\\Models\\Support\\SupportTicket;
use App\\Models\\User;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Pagination\\LengthAwarePaginator;

class AdminUserService
{
    /**
     * Recherche centralisée et paginée des comptes.
     *
     * Le profil métier est filtré séparément des rôles administratifs.
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = User::query()
            ->with([
                'roles:id,name,display_name',
                'profile:user_id,phone,avatar,city,country',
            ])
            ->withCount([
                'listings as listings_count',
                'listingFavorites as listing_favorites_count',
                'listingReviews as listing_reviews_count',
                'visitsAsTenant as visits_requested_count',
                'visitsAsOwner as visits_received_count',
                'supportTickets as support_tickets_count',
            ]);

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('users.name', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%")
                    ->orWhereHas('profile', fn (Builder $profile) => $profile
                        ->where('phone', 'like', "%{$search}%"));

                if (ctype_digit($search)) {
                    $builder->orWhere('users.id', (int) $search);
                }
            });
        }

        if (!empty($filters['profile_type'])) {
            $profileRoles = $filters['profile_type'] === 'tenant'
                ? ['tenant', 'client']
                : ['owner', 'seller'];

            $query->whereHas('roles', fn (Builder $roles) => $roles
                ->whereIn('roles.name', $profileRoles)
                ->where('roles.is_active', true));
        }

        if (!empty($filters['role'])) {
            $query->whereHas('roles', fn (Builder $roles) => $roles
                ->where('roles.name', $filters['role'])
                ->where('roles.is_active', true));
        }

        if (!empty($filters['status'])) {
            match ($filters['status']) {
                'active' => $query->where('users.is_active', true)
                    ->where(fn (Builder $status) => $status->where('users.account_status', 'active')->orWhereNull('users.account_status')),
                'inactive', 'deactivated' => $query->where(function (Builder $status): void {
                    $status->where('users.account_status', 'deactivated')
                        ->orWhere(function (Builder $legacy): void {
                            $legacy->whereNull('users.account_status')
                                ->where('users.is_active', false);
                        });
                }),
                default => $query->where('users.account_status', $filters['status']),
            };
        }

        if (filter_var($filters['needs_attention'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where(function (Builder $attention): void {
                $attention->whereHas('supportTickets', fn (Builder $tickets) => $tickets
                    ->whereIn('status', ['open', 'pending', 'reopened']))
                    ->orWhereHas('ownedListingReviewReports', fn (Builder $reports) => $reports
                        ->whereIn('status', ['open', 'pending']));
            });
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = $filters['sort_direction'] ?? 'desc';

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->orderBy('users.id', 'desc')
            ->paginate(
                $filters['per_page'] ?? 20,
                ['users.*'],
                'page',
                $filters['page'] ?? 1
            )
            ->withQueryString();
    }

    /**
     * Compteurs métier uniquement : aucune donnée de commande ou de vente.
     */
    public function activityFor(User $user): array
    {
        $activity = [
            'support_tickets_count' => $user->supportTickets()->count(),
        ];

        if ($user->isOwner()) {
            $listings = $user->listings();

            $activity['owner'] = [
                'listings_total' => (clone $listings)->count(),
                'listings_published' => (clone $listings)->where('status', 'published')->count(),
                'listings_available' => (clone $listings)->where('availability_status', 'available')->count(),
                'listings_rented' => (clone $listings)->where('availability_status', 'rented')->count(),
                'listings_removed' => (clone $listings)->where('moderation_status', 'removed')->count(),
                'visits_received' => $user->visitsAsOwner()->count(),
                'visits_pending' => $user->visitsAsOwner()->whereIn('status', ['pending', 'awaiting_tenant_confirmation', 'reschedule_pending'])->count(),
                'visits_confirmed' => $user->visitsAsOwner()->where('status', 'confirmed')->count(),
                'visits_completed' => $user->visitsAsOwner()->where('status', 'completed')->count(),
                'reviews_published' => ListingReview::query()
                    ->whereHas('listing', fn (Builder $query) => $query->where('owner_id', $user->id))
                    ->where('status', 'published')
                    ->count(),
                'reviews_reported' => ListingReviewReport::query()
                    ->where('owner_id', $user->id)
                    ->whereIn('status', ['open', 'pending'])
                    ->count(),
            ];
        }

        if ($user->isTenant()) {
            $activity['tenant'] = [
                'favorites_total' => $user->listingFavorites()->count(),
                'visits_requested' => $user->visitsAsTenant()->count(),
                'visits_pending' => $user->visitsAsTenant()->whereIn('status', ['pending', 'awaiting_tenant_confirmation', 'reschedule_pending'])->count(),
                'visits_confirmed' => $user->visitsAsTenant()->where('status', 'confirmed')->count(),
                'visits_completed' => $user->visitsAsTenant()->where('status', 'completed')->count(),
                'visits_cancelled' => $user->visitsAsTenant()->whereIn('status', ['cancelled', 'rejected', 'expired', 'no_show'])->count(),
                'reviews_published' => ListingReview::query()
                    ->where('tenant_id', $user->id)
                    ->where('status', 'published')
                    ->count(),
            ];
        }

        return $activity;
    }
}
