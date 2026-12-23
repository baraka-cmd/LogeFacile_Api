<?php

namespace Database\Seeders;

use App\Models\AnnonceImage;
use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\Marketing\Banner;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\User;
use App\Models\User\Role;
use App\Models\User\UserProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class LogeFacileDemoSeeder extends Seeder
{
    private const PASSWORD = 'LogeFacileDemo2026!';

    private const LISTINGS = [
        [
            'owner' => 0,
            'title' => 'Maison familiale avec cour à Himbi',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 450,
            'bedrooms' => 3,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Maison familiale avec cour, trois chambres et accès facile aux services du quartier.',
            'photos' => [1, 2, 3, 4],
        ],
        [
            'owner' => 0,
            'title' => 'Appartement lumineux aux Volcans',
            'property_type' => 'apartment',
            'neighborhood' => 'Les Volcans',
            'monthly_rent' => 320,
            'bedrooms' => 2,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Appartement de deux chambres, séjour lumineux et cuisine séparée.',
            'photos' => [5, 6, 7, 8],
        ],
        [
            'owner' => 0,
            'title' => 'Studio meublé près du centre de Goma',
            'property_type' => 'studio',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'bedrooms' => 1,
            'availability_status' => 'rented',
            'description' => 'Annonce de démonstration LogeFacile. Studio meublé avec pièce de vie, coin cuisine et salle d’eau.',
            'photos' => [9, 10, 11, 12],
        ],
        [
            'owner' => 1,
            'title' => 'Villa avec jardin à Kyeshero',
            'property_type' => 'villa',
            'neighborhood' => 'Kyeshero',
            'monthly_rent' => 680,
            'bedrooms' => 4,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Villa spacieuse de quatre chambres avec jardin et espace de stationnement.',
            'photos' => [13, 14, 15, 16],
        ],
        [
            'owner' => 1,
            'title' => 'Appartement deux chambres à Himbi',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 290,
            'bedrooms' => 2,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Appartement pratique avec deux chambres, salon et accès indépendant.',
            'photos' => [17, 18, 19, 20],
        ],
        [
            'owner' => 1,
            'title' => 'Maison avec terrasse à Katindo',
            'property_type' => 'house',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 390,
            'bedrooms' => 3,
            'availability_status' => 'rented',
            'description' => 'Annonce de démonstration LogeFacile. Maison de trois chambres avec terrasse et cour clôturée.',
            'photos' => [21, 22, 23, 24],
        ],
        [
            'owner' => 2,
            'title' => 'Maison moderne à Les Volcans',
            'property_type' => 'house',
            'neighborhood' => 'Les Volcans',
            'monthly_rent' => 520,
            'bedrooms' => 3,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Maison moderne de trois chambres, séjour ouvert et espace extérieur.',
            'photos' => [25, 26, 27, 28],
        ],
        [
            'owner' => 2,
            'title' => 'Studio calme à Kyeshero',
            'property_type' => 'studio',
            'neighborhood' => 'Kyeshero',
            'monthly_rent' => 160,
            'bedrooms' => 1,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Studio fonctionnel situé dans un environnement calme, idéal pour une personne.',
            'photos' => [29, 30, 31, 32],
        ],
        [
            'owner' => 2,
            'title' => 'Appartement familial à Ndosho',
            'property_type' => 'apartment',
            'neighborhood' => 'Ndosho',
            'monthly_rent' => 240,
            'bedrooms' => 2,
            'availability_status' => 'rented',
            'description' => 'Annonce de démonstration LogeFacile. Appartement de deux chambres avec pièce de vie et cuisine indépendante.',
            'photos' => [33, 34, 35, 36],
        ],
        [
            'owner' => 3,
            'title' => 'Villa familiale avec cour à Himbi',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 750,
            'bedrooms' => 5,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Grande villa de cinq chambres avec cour aménagée et plusieurs espaces de rangement.',
            'photos' => [37, 38, 39, 40],
        ],
        [
            'owner' => 3,
            'title' => 'Appartement avec balcon à Katindo',
            'property_type' => 'apartment',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 275,
            'bedrooms' => 2,
            'availability_status' => 'available',
            'description' => 'Annonce de démonstration LogeFacile. Appartement de deux chambres avec balcon et lumière naturelle.',
            'photos' => [41, 42, 43, 44],
        ],
        [
            'owner' => 3,
            'title' => 'Maison indépendante à Mugunga',
            'property_type' => 'house',
            'neighborhood' => 'Mugunga',
            'monthly_rent' => 210,
            'bedrooms' => 2,
            'availability_status' => 'rented',
            'description' => 'Annonce de démonstration LogeFacile. Maison indépendante de deux chambres avec cour et accès sécurisé.',
            'photos' => [45, 46, 47, 48],
        ],
    ];

    private const BANNERS = [
        [
            'title' => 'Trouvez votre prochain logement',
            'subtitle' => 'Des annonces immobilières à Goma',
            'description' => 'Parcourez les logements disponibles et contactez directement leur propriétaire.',
            'image_number' => 49,
        ],
        [
            'title' => 'Des maisons pour chaque besoin',
            'subtitle' => 'Maisons, appartements, studios et villas',
            'description' => 'Explorez plusieurs types de logements et choisissez selon vos critères.',
            'image_number' => 50,
        ],
        [
            'title' => 'Enregistrez vos logements favoris',
            'subtitle' => 'Retrouvez facilement vos annonces',
            'description' => 'Ajoutez une annonce à vos favoris pour la retrouver rapidement.',
            'image_number' => 51,
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException(
                'Les données de démonstration LogeFacile ne peuvent être semées qu’en environnement local.',
            );
        }

        DB::transaction(function (): void {
            $ownerRole = Role::where('name', 'owner')->firstOrFail();
            $tenantRole = Role::where('name', 'tenant')->firstOrFail();

            $owners = collect([
                ['name' => 'Propriétaire démo 1', 'email' => 'proprietaire1@logefacile.test', 'phone' => '+243000000101'],
                ['name' => 'Propriétaire démo 2', 'email' => 'proprietaire2@logefacile.test', 'phone' => '+243000000102'],
                ['name' => 'Propriétaire démo 3', 'email' => 'proprietaire3@logefacile.test', 'phone' => '+243000000103'],
                ['name' => 'Propriétaire démo 4', 'email' => 'proprietaire4@logefacile.test', 'phone' => '+243000000104'],
            ])->map(fn (array $data): User => $this->demoUser($data, $ownerRole));

            foreach ($owners as $owner) {
                OwnerVerificationCase::query()->firstOrCreate(
                    ['reference' => 'OV-LOGEFACILE-DEMO-'.$owner->id],
                    [
                        'owner_id' => $owner->id,
                        'representation_type' => 'owner',
                        'status' => 'approved',
                        'identity_status' => 'verified',
                        'authority_status' => 'verified',
                        'submitted_at' => now(),
                        'decided_at' => now(),
                        'decision_reason' => 'Compte de démonstration local LogeFacile.',
                    ],
                );
            }

            $tenants = collect([
                ['name' => 'Locataire démo 1', 'email' => 'locataire1@logefacile.test', 'phone' => '+243000000201'],
                ['name' => 'Locataire démo 2', 'email' => 'locataire2@logefacile.test', 'phone' => '+243000000202'],
            ])->map(fn (array $data): User => $this->demoUser($data, $tenantRole));

            $listings = collect(self::LISTINGS)->map(function (array $data) use ($owners): Listing {
                $owner = $owners->get($data['owner']);
                $listing = Listing::withTrashed()->firstOrNew([
                    'owner_id' => $owner->id,
                    'title' => $data['title'],
                ]);
                if ($listing->trashed()) {
                    $listing->restore();
                }

                $listing->fill([
                    'property_type' => $data['property_type'],
                    'neighborhood' => $data['neighborhood'],
                    'monthly_rent' => $data['monthly_rent'],
                    'currency' => 'USD',
                    'bedrooms' => $data['bedrooms'],
                    'description' => $data['description'],
                    'status' => 'published',
                    'moderation_status' => 'normal',
                    'moderation_reason' => null,
                    'availability_status' => $data['availability_status'],
                ])->save();

                foreach ($data['photos'] as $position => $number) {
                    $path = "annonces/demo/{$listing->id}/photo-".($position + 1).'.jpg';
                    $this->copySourceImage($number, $path);
                    AnnonceImage::updateOrCreate(
                        ['annonce_id' => $listing->id, 'position' => $position],
                        [
                            'image_path' => $path,
                            'mime_type' => 'image/jpeg',
                            'file_size' => Storage::disk('public')->size($path),
                        ],
                    );
                }

                return $listing;
            });

            foreach ([[$listings[0], $listings[1], $listings[4], $listings[6]], [$listings[0], $listings[3], $listings[5], $listings[8]]] as $index => $favorites) {
                $tenant = $tenants->get($index);
                foreach ($favorites as $listing) {
                    ListingFavorite::updateOrCreate([
                        'user_id' => $tenant->id,
                        'listing_id' => $listing->id,
                    ]);
                }
            }

            foreach (self::BANNERS as $order => $data) {
                $path = 'banners/logefacile/demo-'.$order.'.jpg';
                $this->copySourceImage($data['image_number'], $path);
                $banner = Banner::withTrashed()->firstOrNew(['title' => $data['title']]);
                if ($banner->trashed()) {
                    $banner->restore();
                }
                $banner->fill([
                    'subtitle' => $data['subtitle'],
                    'description' => $data['description'],
                    'image' => $path,
                    'image_mobile' => $path,
                    'thumbnail' => $path,
                    'target_type' => 'internal_route',
                    'target_id' => null,
                    'target_key' => 'listings',
                    'external_url' => null,
                    'position' => 'home_top',
                    'sort_order' => $order,
                    'start_date' => null,
                    'end_date' => null,
                    'is_active' => true,
                    'is_animated' => false,
                ])->save();
            }

            Banner::whereIn('title', [
                'Soldes d’été',
                'Nouveaux Smartphones',
                'Mode Tendance',
                'Livraison Gratuite',
            ])->update(['is_active' => false]);
        });
    }

    private function demoUser(array $data, Role $role): User
    {
        $user = User::withTrashed()->firstOrNew(['email' => $data['email']]);
        if ($user->trashed()) {
            $user->restore();
        }

        $user->fill([
            'name' => $data['name'],
            'password' => Hash::make(self::PASSWORD),
            'is_active' => true,
            'account_status' => 'active',
            'email_verified_at' => now(),
            'suspended_at' => null,
            'suspension_ends_at' => null,
            'suspension_reason' => null,
            'banned_at' => null,
            'ban_reason' => null,
        ])->save();
        $user->roles()->sync([$role->id]);

        $profile = UserProfile::withTrashed()->firstOrNew(['user_id' => $user->id]);
        if ($profile->trashed()) {
            $profile->restore();
        }
        $profile->fill([
            'first_name' => $data['name'],
            'last_name' => 'LogeFacile',
            'phone' => $data['phone'],
            'public_phone' => $data['phone'],
            'contact_phone_visible' => true,
            'country' => 'République démocratique du Congo',
            'city' => 'Goma',
            'language' => 'fr',
            'currency' => 'USD',
            'newsletter_subscribed' => false,
            'sms_notifications' => false,
            'push_notifications' => false,
        ])->save();

        return $user;
    }

    private function copySourceImage(int $number, string $destination): void
    {
        $filename = "maison ({$number}).jpg";
        $source = __DIR__.'/assets/logefacile/'.$filename;
        if (! is_file($source)) {
            throw new RuntimeException("Image de démonstration introuvable : {$filename}");
        }

        $contents = file_get_contents($source);
        if ($contents === false || ! Storage::disk('public')->put($destination, $contents)) {
            throw new RuntimeException("Impossible de copier l’image de démonstration : {$filename}");
        }
    }

}
