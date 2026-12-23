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
        // Toutes les requêtes sont limitées au propriétaire authentifié.
        $listings = Listing::query()->where('owner_id', $owner->id);
        $visits = Visit::query()->where('owner_id', $owner->id);
        $reviews = ListingReview::query()->whereHas(
            'listing',
            fn ($query) => $query->withTrashed()->where('owner_id', $owner->id),
        );

        $todayStart = now()->startOfDay();
        $tomorrowStart = $todayStart->copy()->addDay();

        $statistics = [
            'total_annonces' => (clone $listings)->count(),
            'logements_disponibles' => (clone $listings)
                ->where('status', 'published')
                ->where('availability_status', 'available')
                ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated'])
                ->count(),
            'logements_loues' => (clone $listings)
                ->where('availability_status', 'rented')
                ->count(),
            'annonces_brouillon' => (clone $listings)->where('status', 'draft')->count(),
            // Les états publiables et les états nécessitant une action de modération sont distingués.
            'annonces_a_corriger' => (clone $listings)
                ->whereIn('moderation_status', ['pending', 'flagged', 'under_review', 'removed'])
                ->count(),
            'visites_en_attente' => (clone $visits)->where(function ($query) {
                $query->where('status', 'pending')
                    ->orWhere(function ($reschedule) {
                        $reschedule->where('status', 'reschedule_pending')
                            ->whereColumn('proposed_by', 'tenant_id');
                    });
            })->count(),
            'visites_aujourdhui' => (clone $visits)
                ->where('status', 'confirmed')
                ->where('scheduled_at', '>=', $todayStart)
                ->where('scheduled_at', '<', $tomorrowStart)
                ->count(),
            'visites_a_venir' => (clone $visits)
                ->where('status', 'confirmed')
                ->where('scheduled_at', '>=', $tomorrowStart)
                ->count(),
            'avis_total' => (clone $reviews)->count(),
            'avis_publies' => (clone $reviews)->where('status', 'published')->count(),
            'note_moyenne' => round((float) ((clone $reviews)
                ->where('status', 'published')
                ->avg('rating') ?? 0), 1),
            'avis_sans_reponse' => (clone $reviews)
                ->where('status', 'published')
                ->whereDoesntHave('response')
                ->count(),
        ];

        // Le propriétaire doit voir ses annonces récentes quel que soit leur état
        // afin de pouvoir retrouver un brouillon, une annonce louée ou à corriger.
        $recentListings = (clone $listings)
            ->with('image')
            ->latest('updated_at')
            ->limit(5)
            ->get();

        $visitRelations = [
            'listing' => fn ($query) => $query->withTrashed()->with('image'),
            'tenant.profile',
        ];
        $pendingVisitList = (clone $visits)
            ->with($visitRelations)
            ->where(function ($query) {
                $query->where('status', 'pending')
                    ->orWhere(function ($reschedule) {
                        $reschedule->where('status', 'reschedule_pending')
                            ->whereColumn('proposed_by', 'tenant_id');
                    });
            })
            ->latest('updated_at')
            ->limit(5)
            ->get();

        $todayVisitList = (clone $visits)
            ->with($visitRelations)
            ->where('status', 'confirmed')
            ->where('scheduled_at', '>=', $todayStart)
            ->where('scheduled_at', '<', $tomorrowStart)
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get();

        $upcomingVisitList = (clone $visits)
            ->with($visitRelations)
            ->where('status', 'confirmed')
            ->where('scheduled_at', '>=', $tomorrowStart)
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get();

        // L'activité récente exclut les demandes en attente et les rendez-vous
        // confirmés aujourd'hui ou dans le futur, déjà affichés ci-dessus.
        $recentVisits = (clone $visits)
            ->with($visitRelations)
            ->where(function ($query) use ($todayStart) {
                $query->whereNotIn('status', ['pending', 'reschedule_pending', 'confirmed'])
                    ->orWhere(function ($confirmed) use ($todayStart) {
                        $confirmed->where('status', 'confirmed')
                            ->where('scheduled_at', '<', $todayStart);
                    });
            })
            ->latest('updated_at')
            ->limit(5)
            ->get();

        $recentReviews = (clone $reviews)
            ->with(['listing' => fn ($query) => $query->withTrashed(), 'tenant.profile'])
            ->where('status', 'published')
            ->latest('created_at')
            ->limit(5)
            ->get();

        $trendStart = now()->startOfDay()->subDays(6);
        $trendCounts = (clone $visits)
            ->where('created_at', '>=', $trendStart)
            ->selectRaw('DATE(created_at) as visit_day, COUNT(*) as total')
            ->groupBy('visit_day')
            ->orderBy('visit_day')
            ->pluck('total', 'visit_day');

        $visitTrend = collect(range(0, 6))->map(function (int $offset) use ($trendStart, $trendCounts) {
            $day = $trendStart->copy()->addDays($offset);
            $date = $day->toDateString();

            return [
                'date' => $date,
                'label' => $day->format('d/m'),
                'count' => (int) $trendCounts->get($date, 0),
            ];
        })->all();

        $onboarding = $this->ownerOnboarding($owner);
        $onboardingSteps = collect($onboarding['steps'])->keyBy('id');
        $alerts = [];
        if ($statistics['annonces_brouillon'] > 0) {
            $alerts[] = [
                'id' => 'draft_listings',
                'title' => $statistics['annonces_brouillon'].' annonce(s) en brouillon',
                'message' => 'Finalisez vos annonces pour les publier',
                'action' => 'owner_listings_drafts',
            ];
        }
        if (! ($onboardingSteps->get('profile_completed')['completed'] ?? false)) {
            $alerts[] = [
                'id' => 'owner_profile_incomplete',
                'title' => 'Votre profil est incomplet',
                'message' => 'Ajoutez vos informations de contact',
                'action' => 'owner_profile',
            ];
        }
        if ($statistics['visites_en_attente'] > 0) {
            $alerts[] = [
                'id' => 'pending_visits',
                'title' => $statistics['visites_en_attente'] === 1
                    ? '1 demande de visite'
                    : $statistics['visites_en_attente'].' demandes de visite',
                'message' => 'À examiner',
                'action' => 'owner_visits_pending',
            ];
        }
        if ($statistics['visites_aujourdhui'] > 0) {
            $alerts[] = [
                'id' => 'today_visits',
                'title' => $statistics['visites_aujourdhui'] === 1
                    ? '1 visite prévue aujourd’hui'
                    : $statistics['visites_aujourdhui'].' visites prévues aujourd’hui',
                'message' => 'Consultez les détails de vos rendez-vous',
                'action' => 'owner_visits_today',
            ];
        }
        if ($statistics['annonces_a_corriger'] > 0) {
            $alerts[] = [
                'id' => 'listings_flagged',
                'title' => $statistics['annonces_a_corriger'].' annonce(s) signalée(s) par la modération',
                'message' => 'Consultez les motifs de modération et suivez les indications affichées sur vos annonces',
                'action' => 'owner_listings_attention',
            ];
        }
        if ($statistics['avis_sans_reponse'] > 0) {
            $alerts[] = [
                'id' => 'unanswered_reviews',
                'title' => $statistics['avis_sans_reponse'].' avis sans réponse',
                'message' => 'Répondez aux locataires',
                'action' => 'owner_reviews',
            ];
        }

        return [
            'owner' => $owner->loadMissing('profile'),
            'statistics' => $statistics,
            'recent_listings' => $recentListings,
            'pending_visits' => $pendingVisitList,
            'today_visits' => $todayVisitList,
            'recent_visits' => $recentVisits,
            'upcoming_visits' => $upcomingVisitList,
            'visit_trend' => $visitTrend,
            'recent_reviews' => $recentReviews,
            'alerts' => $alerts,
            'onboarding' => $onboarding,
        ];
    }

    private function ownerOnboarding(User $owner): array
    {
        $profile = $owner->profile;
        $listings = Listing::query()->where('owner_id', $owner->id);

        // Aucun parcours de vérification propriétaire actionnable n'est encore exposé.
        // Ne pas inventer une action ni réutiliser le KYC vendeur.
        $profileCompleted = filled($profile?->first_name)
            && filled($profile?->last_name)
            && filled($profile?->phone);
        $published = (clone $listings)
            ->where('status', 'published')
            ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated'])
            ->exists();
        $available = (clone $listings)
            ->where('status', 'published')
            ->where('availability_status', 'available')
            ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated'])
            ->exists();

        // Si la première annonce n'est pas encore publiable, ouvrir le brouillon
        // ou l'annonce signalée existante plutôt que créer un doublon.
        $firstListingTarget = null;
        if (! $published) {
            $firstListingTarget = (clone $listings)
                ->where(function ($query) {
                    $query->where('status', 'draft')
                        ->orWhereIn('moderation_status', ['pending', 'flagged', 'under_review', 'removed']);
                })
                ->latest('updated_at')
                ->first(['id']);
        }

        // La qualité d'une annonce ne dépend pas de sa disponibilité :
        // un logement loué peut déjà avoir une fiche complète et de qualité.
        $qualityListing = (clone $listings)
            ->where('status', 'published')
            ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated'])
            ->whereHas('image')
            ->where('title', '!=', '')
            ->where('neighborhood', '!=', '')
            ->where('description', '!=', '')
            ->where('monthly_rent', '>', 0)
            ->orderBy('id')
            ->first(['id']);

        // Si aucune annonce complète n'existe, l'étape doit ouvrir une annonce
        // réellement modifiable ; sans annonce, elle doit proposer la création.
        $qualityTarget = null;
        if ($qualityListing === null) {
            $qualityTarget = (clone $listings)
                ->where('status', 'published')
                ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated'])
                ->latest('updated_at')
                ->first(['id']);

            $qualityTarget ??= (clone $listings)
                ->latest('updated_at')
                ->first(['id']);
        }

        $steps = [
            [
                'id' => 'profile_completed',
                'title' => 'Complétez votre profil',
                'completed' => (bool) $profileCompleted,
                'action' => 'owner_profile',
            ],
            [
                'id' => 'first_listing_published',
                'title' => 'Ajoutez et publiez votre premier logement',
                'completed' => $published,
                'action' => $published
                    ? 'manage_listings'
                    : ($firstListingTarget !== null ? 'listing_detail' : 'create_listing'),
                'listing_id' => $firstListingTarget?->id,
            ],
            [
                'id' => 'availability_confirmed',
                'title' => 'Confirmez la disponibilité',
                'completed' => $available,
                'action' => 'manage_listings',
            ],
            [
                'id' => 'first_listing_quality_checked',
                'title' => 'Finalisez la qualité de votre annonce',
                'completed' => $qualityListing !== null,
                'action' => $qualityListing !== null
                    ? 'manage_listings'
                    : ($qualityTarget !== null ? 'listing_detail' : 'create_listing'),
                'listing_id' => $qualityTarget?->id,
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
