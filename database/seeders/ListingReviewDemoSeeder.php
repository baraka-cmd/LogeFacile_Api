<?php

namespace Database\Seeders;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ListingReviewDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->ensureLocalDatabase();

        $owner = $this->activeUserWithRole('vendeur@shoppro.com', 'owner');
        $fixtures = [
            [
                'listing_id' => 15,
                'tenant_email' => 'marie@example.com',
                'days_ago' => 34,
                'rating' => 5,
                'title' => 'Une visite très agréable',
                'content' => 'Le logement est lumineux et correspond bien aux photos. Le quartier est agréable et le propriétaire a pris le temps de répondre à toutes mes questions.',
                'condition_rating' => 5,
                'listing_accuracy_rating' => 5,
                'location_rating' => 4,
                'owner_behavior_rating' => 5,
                'value_rating' => 5,
            ],
            [
                'listing_id' => 16,
                'tenant_email' => 'paul@example.com',
                'days_ago' => 28,
                'rating' => 4,
                'title' => 'Belle villa et accueil soigné',
                'content' => 'La villa est spacieuse et bien entretenue. La visite s’est déroulée à l’heure et les équipements présentés correspondaient à l’annonce.',
                'condition_rating' => 4,
                'listing_accuracy_rating' => 5,
                'location_rating' => 4,
                'owner_behavior_rating' => 5,
                'value_rating' => 4,
            ],
            [
                'listing_id' => 17,
                'tenant_email' => 'sophie@example.com',
                'days_ago' => 21,
                'rating' => 5,
                'title' => 'Appartement conforme à mes attentes',
                'content' => 'La résidence est calme et l’appartement est bien agencé. J’ai apprécié la clarté des informations et la disponibilité pendant la visite.',
                'condition_rating' => 5,
                'listing_accuracy_rating' => 5,
                'location_rating' => 5,
                'owner_behavior_rating' => 5,
                'value_rating' => 4,
            ],
            [
                'listing_id' => 18,
                'tenant_email' => 'david@example.com',
                'days_ago' => 15,
                'rating' => 3,
                'title' => 'Une visite utile malgré quelques réserves',
                'content' => 'La maison est agréable et la visite m’a permis de bien comprendre son agencement. Certains détails d’entretien mériteraient toutefois une amélioration.',
                'condition_rating' => 3,
                'listing_accuracy_rating' => 4,
                'location_rating' => 4,
                'owner_behavior_rating' => 4,
                'value_rating' => 3,
            ],
            [
                'listing_id' => 13,
                'tenant_email' => 'claire@example.com',
                'days_ago' => 9,
                'rating' => 4,
                'title' => 'Bon emplacement et visite claire',
                'content' => 'Le logement est bien situé et les pièces sont agréables. La visite était claire, avec des réponses précises sur les conditions de location.',
                'condition_rating' => 4,
                'listing_accuracy_rating' => 4,
                'location_rating' => 5,
                'owner_behavior_rating' => 4,
                'value_rating' => 4,
            ],
        ];

        foreach ($fixtures as $fixture) {
            $listing = Listing::query()
                ->whereKey($fixture['listing_id'])
                ->where('owner_id', $owner->id)
                ->where('status', 'published')
                ->first();

            if (! $listing) {
                throw new RuntimeException(
                    "L’annonce publiée {$fixture['listing_id']} du propriétaire attendu est introuvable.",
                );
            }

            $tenant = $this->activeUserWithRole($fixture['tenant_email'], 'tenant');

            if (ListingReview::query()
                ->where('listing_id', $listing->id)
                ->where('tenant_id', $tenant->id)
                ->exists()) {
                continue;
            }

            $this->seedReview($owner, $tenant, $listing, $fixture);
        }
    }

    /**
     * @param array<string, int|string> $fixture
     */
    private function seedReview(
        User $owner,
        User $tenant,
        Listing $listing,
        array $fixture,
    ): void {
        DB::transaction(function () use ($owner, $tenant, $listing, $fixture): void {
            $completedAt = CarbonImmutable::now()
                ->subDays((int) $fixture['days_ago'])
                ->setTime(10, 0);
            $reference = sprintf('DEMO-REV-%d-%d-%d', $owner->id, $listing->id, $tenant->id);

            $visit = Visit::query()->firstOrCreate(
                ['reference' => $reference],
                [
                    'listing_id' => $listing->id,
                    'tenant_id' => $tenant->id,
                    'owner_id' => $owner->id,
                    'requested_for' => $completedAt->subDays(2),
                    'scheduled_at' => $completedAt,
                    'confirmed_at' => $completedAt->subDays(1),
                    'completed_at' => $completedAt,
                    'status' => 'completed',
                    'message' => 'Visite de démonstration locale liée à un avis de test.',
                ],
            );

            if (
                $visit->listing_id !== $listing->id
                || $visit->tenant_id !== $tenant->id
                || $visit->owner_id !== $owner->id
                || $visit->status !== 'completed'
            ) {
                throw new RuntimeException(
                    "La visite de démonstration {$reference} existe avec des données incompatibles.",
                );
            }

            VisitStatusHistory::query()->firstOrCreate(
                [
                    'visit_id' => $visit->id,
                    'action' => 'completed',
                    'new_status' => 'completed',
                ],
                [
                    'old_status' => 'confirmed',
                    'changed_by' => $owner->id,
                    'reason' => 'Visite de démonstration locale pour test des avis.',
                    'metadata' => ['source' => 'listing_review_demo_seeder'],
                    'created_at' => $completedAt,
                    'updated_at' => $completedAt,
                ],
            );

            ListingReview::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'listing_id' => $listing->id,
                ],
                [
                    'visit_id' => $visit->id,
                    'rating' => $fixture['rating'],
                    'condition_rating' => $fixture['condition_rating'],
                    'listing_accuracy_rating' => $fixture['listing_accuracy_rating'],
                    'location_rating' => $fixture['location_rating'],
                    'owner_behavior_rating' => $fixture['owner_behavior_rating'],
                    'value_rating' => $fixture['value_rating'],
                    'title' => $fixture['title'],
                    'content' => $fixture['content'],
                    'status' => 'published',
                    'created_at' => $completedAt->addDays(1),
                    'updated_at' => $completedAt->addDays(1),
                ],
            );
        });
    }

    private function activeUserWithRole(string $email, string $role): User
    {
        $user = User::query()->with('roles')->where('email', $email)->first();
        if (
            ! $user
            || ! $user->is_active
            || ! $user->roles->contains('name', $role)
            || ($role === 'tenant' && ($user->isOwner() || $user->isSeller()))
        ) {
            throw new RuntimeException(
                "Le compte local actif {$email} avec le rôle {$role} est requis.",
            );
        }

        return $user;
    }

    private function ensureLocalDatabase(): void
    {
        $connection = config('database.connections.mysql');
        if (
            ! app()->environment('local')
            || config('database.default') !== 'mysql'
            || ! in_array($connection['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
            || ($connection['database'] ?? null) !== 'logefacile_db'
        ) {
            throw new RuntimeException(
                'Les avis de démonstration sont réservés à la base MySQL locale logefacile_db.',
            );
        }
    }
}
