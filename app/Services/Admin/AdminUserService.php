<?php

namespace App\Services\Admin;

use App\Models\ListingFavorite;
use App\Models\ListingReview;
use App\Models\Visit;
use App\Models\ListingReviewReport;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class AdminUserService
{
    /**
     * Recherche centralisée et paginée des comptes.
     *
     * Le profil métier est filtré séparément des rôles administratifs.
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = User::query();

        // Les comptes supprimés logiquement ne sont inclus que dans la vue dédiée.
        if (($filters['status'] ?? null) === 'deleted') {
            $query->withTrashed()->whereNotNull('users.deleted_at');
        }

        $query->with([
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

            // Si la saisie correspond à un ID existant, l’ID exact prévaut.
            // Sinon, la recherche textuelle couvre nom, email, téléphone et nom de profil.
            $idLookup = User::query();
            if (($filters['status'] ?? null) === 'deleted') {
                $idLookup->withTrashed();
            }

            if (ctype_digit($search) && $idLookup->whereKey((int) $search)->exists()) {
                $query->whereKey((int) $search);
            } else {
                $normalizedPhone = preg_replace('/\\D+/', '', $search) ?? '';

                $query->where(function (Builder $builder) use ($search, $normalizedPhone): void {
                    $builder->where('users.name', 'like', "%{$search}%")
                        ->orWhere('users.email', 'like', "%{$search}%")
                        ->orWhereHas('profile', function (Builder $profile) use ($search, $normalizedPhone): void {
                            $profile->where('phone', 'like', "%{$search}%")
                                ->orWhere('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%");

                            if ($normalizedPhone !== '') {
                                $profile->orWhereRaw(
                                    "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?",
                                    ['%'.$normalizedPhone.'%'],
                                );
                            }
                        });
                });
            }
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
                'deleted' => null,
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
     * Listes métier individuelles, paginées et limitées au compte ciblé.
     */
    public function paginateActivity(User $user, string $section, int $perPage): LengthAwarePaginator
    {
        $query = match ($section) {
            'visits' => Visit::query()
                ->with('listing:id,title,neighborhood,monthly_rent,currency')
                ->where(function (Builder $visits) use ($user): void {
                    if ($user->isOwner() && !$user->isTenant()) {
                        $visits->where('owner_id', $user->id);
                    } elseif ($user->isTenant() && !$user->isOwner()) {
                        $visits->where('tenant_id', $user->id);
                    } else {
                        $visits->where('tenant_id', $user->id)
                            ->orWhere('owner_id', $user->id);
                    }
                })
                ->latest('created_at'),
            'reviews' => ListingReview::query()
                ->with('listing:id,title,neighborhood')
                ->withCount('reports')
                ->where(function (Builder $reviews) use ($user): void {
                    if ($user->isOwner() && !$user->isTenant()) {
                        $reviews->whereHas('listing', fn (Builder $listing) => $listing->where('owner_id', $user->id));
                    } elseif ($user->isTenant() && !$user->isOwner()) {
                        $reviews->where('tenant_id', $user->id);
                    } else {
                        $reviews->where('tenant_id', $user->id)
                            ->orWhereHas('listing', fn (Builder $listing) => $listing->where('owner_id', $user->id));
                    }
                })
                ->latest('created_at'),
            'favorites' => ListingFavorite::query()
                ->with('listing:id,title,neighborhood,monthly_rent,currency,availability_status')
                ->where('user_id', $user->id)
                ->latest('created_at'),
            'support' => SupportTicket::query()
                ->with('listing:id,title,neighborhood')
                ->withCount('messages')
                ->where('user_id', $user->id)
                ->latest('created_at'),
            default => throw new \InvalidArgumentException('Section d’activité non prise en charge.'),
        };

        $paginator = $query->paginate($perPage);

        $paginator->getCollection()->transform(function ($item) use ($section): array {
            return match ($section) {
                'visits' => [
                    'id' => $item->id,
                    'reference' => $item->reference,
                    'status' => $item->status,
                    'requested_for' => $item->requested_for?->toIso8601String(),
                    'proposed_for' => $item->proposed_for?->toIso8601String(),
                    'scheduled_at' => $item->scheduled_at?->toIso8601String(),
                    'created_at' => $item->created_at?->toIso8601String(),
                    'listing' => $item->listing ? [
                        'id' => $item->listing->id,
                        'title' => $item->listing->title,
                        'neighborhood' => $item->listing->neighborhood,
                    ] : null,
                ],
                'reviews' => [
                    'id' => $item->id,
                    'rating' => $item->rating,
                    'title' => $item->title,
                    'content' => $item->content,
                    'status' => $item->status,
                    'reports_count' => (int) ($item->reports_count ?? 0),
                    'created_at' => $item->created_at?->toIso8601String(),
                    'listing' => $item->listing ? [
                        'id' => $item->listing->id,
                        'title' => $item->listing->title,
                        'neighborhood' => $item->listing->neighborhood,
                    ] : null,
                ],
                'favorites' => [
                    'id' => $item->id,
                    'created_at' => $item->created_at?->toIso8601String(),
                    'listing' => $item->listing ? [
                        'id' => $item->listing->id,
                        'title' => $item->listing->title,
                        'neighborhood' => $item->listing->neighborhood,
                        'monthly_rent' => (float) $item->listing->monthly_rent,
                        'currency' => $item->listing->currency,
                        'availability_status' => $item->listing->availability_status,
                    ] : null,
                ],
                'support' => [
                    'id' => $item->id,
                    'ticket_number' => $item->ticket_number,
                    'subject' => $item->subject,
                    'category' => $item->category,
                    'status' => $item->status,
                    'priority' => $item->priority,
                    'messages_count' => (int) ($item->messages_count ?? 0),
                    'last_reply_at' => $item->last_reply_at?->toIso8601String(),
                    'created_at' => $item->created_at?->toIso8601String(),
                    'listing' => $item->listing ? [
                        'id' => $item->listing->id,
                        'title' => $item->listing->title,
                        'neighborhood' => $item->listing->neighborhood,
                    ] : null,
                ],
            };
        });

        return $paginator;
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
                'reviews_reported' => ListingReviewReport::query()
                    ->whereHas('review', fn (Builder $review) => $review->where('tenant_id', $user->id))
                    ->whereIn('status', ['open', 'pending'])
                    ->count(),
            ];
        }

        return $activity;
    }
}
