<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\User;
use App\Models\Visit;

class OwnerDashboardService
{
    public function dashboard(User $owner): array
    {
        $baseQuery = Listing::query()->where('owner_id', $owner->id);

        $total = (clone $baseQuery)->count();
        $available = (clone $baseQuery)
            ->where('status', 'published')
            ->where('availability_status', 'available')
            ->where('moderation_status', 'normal')
            ->count();
        $rented = (clone $baseQuery)
            ->where('availability_status', 'rented')
            ->count();

        $recentListings = (clone $baseQuery)
            ->where('status', 'published')
            ->where('moderation_status', 'normal')
            ->with('image')
            ->latest('updated_at')
            ->limit(5)
            ->get();

        $visitBaseQuery = Visit::query()->where('owner_id', $owner->id);
        $pendingVisits = (clone $visitBaseQuery)->where('status', 'pending')->count();
        $upcomingVisits = (clone $visitBaseQuery)
            ->where('status', 'confirmed')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', now())
            ->count();
        $todayVisits = (clone $visitBaseQuery)
            ->where('status', 'confirmed')
            ->whereDate('scheduled_at', now()->toDateString())
            ->count();

        $reviewQuery = ListingReview::query()->whereHas('listing', function ($query) use ($owner) {
            $query->where('owner_id', $owner->id);
        });
        $reviewStats = [
            'total' => (clone $reviewQuery)->count(),
            'published' => (clone $reviewQuery)->where('status', 'published')->count(),
            'average_rating' => (clone $reviewQuery)
                ->where('status', 'published')
                ->avg('rating'),
            'unanswered' => (clone $reviewQuery)
                ->where('status', 'published')
                ->whereDoesntHave('response')
                ->count(),
        ];

        $recentVisits = (clone $visitBaseQuery)
            ->with(['listing.image', 'tenant.profile'])
            ->latest('updated_at')
            ->limit(5)
            ->get();

        $upcomingVisitList = (clone $visitBaseQuery)
            ->with(['listing.image', 'tenant.profile'])
            ->where('status', 'confirmed')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', now())
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get();

        $recentReviews = (clone $reviewQuery)
            ->with(['listing.image', 'tenant.profile'])
            ->where('status', 'published')
            ->latest('updated_at')
            ->limit(5)
            ->get();

        $alerts = [];
        if ($pendingVisits > 0) {
            $alerts[] = [
                'id' => 'pending_visits',
                'title' => $pendingVisits === 1 ? '1 demande de visite' : $pendingVisits.' demandes de visite',
                'message' => 'À examiner',
                'action' => 'owner_visits_pending',
            ];
        }
        if ($todayVisits > 0) {
            $alerts[] = [
                'id' => 'today_visits',
                'title' => $todayVisits === 1 ? '1 visite prévue aujourd’hui' : $todayVisits.' visites prévues aujourd’hui',
                'message' => 'Consultez les détails',
                'action' => 'owner_visits_today',
            ];
        }
        if ($reviewStats['unanswered'] > 0) {
            $alerts[] = [
                'id' => 'unanswered_reviews',
                'title' => $reviewStats['unanswered'].' avis sans réponse',
                'message' => 'Répondez aux locataires',
                'action' => 'owner_reviews',
            ];
        }

        return [
            'owner' => $owner->loadMissing('profile'),
            'statistics' => [
                'total_annonces' => $total,
                'logements_disponibles' => $available,
                'logements_loues' => $rented,
                'visites_en_attente' => $pendingVisits,
                'visites_a_venir' => $upcomingVisits,
                'visites_aujourdhui' => $todayVisits,
                'avis_total' => (int) $reviewStats['total'],
                'avis_publies' => (int) $reviewStats['published'],
                'note_moyenne' => round((float) ($reviewStats['average_rating'] ?? 0), 1),
                'avis_sans_reponse' => (int) $reviewStats['unanswered'],
            ],
            'recent_listings' => $recentListings,
            'recent_visits' => $recentVisits,
            'upcoming_visits' => $upcomingVisitList,
            'recent_reviews' => $recentReviews,
            'alerts' => $alerts,
            'onboarding' => $this->ownerOnboarding($owner),
        ];
    }

    private function ownerOnboarding(User $owner): array
    {
        $profile = $owner->profile;
        $baseQuery = Listing::query()->where('owner_id', $owner->id);
        $firstListing = (clone $baseQuery)->exists();
        $published = (clone $baseQuery)->where('status', 'published')->exists();
        $profileCompleted = filled($profile?->first_name)
            && filled($profile?->last_name)
            && filled($profile?->phone);
        $sellerProfile = $owner->sellerProfile;
        $accountVerified = $owner->email_verified_at !== null
            || $sellerProfile?->is_verified === true
            || $sellerProfile?->kyc_status === 'verified';
        $qualityListing = (clone $baseQuery)
            ->where('status', 'published')
            ->where('availability_status', 'available')
            ->where('moderation_status', 'normal')
            ->whereHas('image')
            ->where('title', '!=', '')
            ->where('neighborhood', '!=', '')
            ->where('description', '!=', '')
            ->where('monthly_rent', '>', 0)
            ->exists();

        $steps = [
            [
                'id' => 'profile_completed',
                'title' => 'Complétez votre profil',
                'completed' => (bool) $profileCompleted,
                'action' => 'owner_profile',
            ],
            [
                'id' => 'account_verified',
                'title' => 'Vérifiez votre compte',
                'completed' => (bool) $accountVerified,
                'action' => 'owner_verification',
            ],
            [
                'id' => 'first_listing_published',
                'title' => 'Ajoutez et publiez votre premier logement',
                'completed' => $published,
                'action' => 'create_listing',
            ],
            [
                'id' => 'availability_confirmed',
                'title' => 'Confirmez la disponibilité',
                'completed' => (clone $baseQuery)
                    ->where('status', 'published')
                    ->where('availability_status', 'available')
                    ->exists(),
                'action' => 'manage_listings',
            ],
            [
                'id' => 'first_listing_quality_checked',
                'title' => 'Finalisez la qualité de votre annonce',
                'completed' => $qualityListing,
                'action' => 'listing_detail',
            ],
        ];

        $completedCount = count(array_filter(
            $steps,
            fn (array $step) => $step['completed'],
        ));

        return [
            'steps' => $steps,
            'completed_count' => $completedCount,
            'total_count' => count($steps),
            'progress' => count($steps) === 0
                ? 0
                : $completedCount / count($steps),
            'dismissed' => $profile?->owner_onboarding_dismissed_at !== null,
        ];
    }
}
