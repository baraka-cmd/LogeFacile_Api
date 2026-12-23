<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Listing;
use App\Models\Message;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class MessagingConversationDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->ensureLocalDatabase();

        $owner = $this->activeUserWithRole('proprietaire1@logefacile.test', 'owner');
        $tenant = $this->activeUserWithRole('locataire1@logefacile.test', 'tenant');
        $otherTenant = $this->activeUserWithRole('locataire2@logefacile.test', 'tenant');
        $otherOwner = $this->activeUserWithRole('proprietaire2@logefacile.test', 'owner');

        $this->seedConversation(
            tenant: $tenant,
            owner: $owner,
            listing: $this->availableListingFor($owner, 15),
            key: 'jean-felix',
            messages: [
                ['tenant', '2026-11-25 09:14:00', 'Bonjour, je vous contacte au sujet de votre maison à Himbi. Est-elle toujours disponible ?'],
                ['owner', '2026-11-25 17:20:00', 'Bonjour Jean, oui, elle est toujours disponible. Je peux vous donner les détails et organiser une visite.'],
                ['tenant', '2026-11-26 08:42:00', 'Merci. Pourriez-vous me préciser le nombre de chambres et les équipements inclus ?'],
                ['owner', '2026-11-26 12:05:00', 'Elle comprend trois chambres, une cuisine équipée et une cour. L’eau et l’électricité sont accessibles.'],
                ['tenant', '2026-12-01 10:16:00', 'Le quartier me convient. Quel est le montant du loyer et quelles sont les conditions de location ?'],
                ['owner', '2026-12-01 18:31:00', 'Le loyer indiqué dans l’annonce est mensuel. Nous pourrons revoir ensemble les modalités pendant la visite.'],
                ['tenant', '2026-12-05 07:55:00', 'Serait-il possible de visiter le logement la semaine prochaine ? Je suis disponible en matinée.'],
                ['owner', '2026-12-05 15:10:00', 'Oui, plusieurs créneaux sont possibles. Envoyez-moi une demande de visite avec le jour qui vous arrange.'],
                ['tenant', '2026-12-10 11:22:00', 'Je viens d’envoyer ma demande pour le 21 décembre. Merci de me confirmer si vous l’avez reçue.'],
                ['owner', '2026-12-10 16:48:00', 'Je l’ai bien reçue. La date est notée et je vous confirmerai le créneau dès que possible.'],
                ['tenant', '2026-12-14 09:03:00', 'Parfait. L’adresse indiquée dans l’annonce est-elle facile à trouver depuis la route principale ?'],
                ['owner', '2026-12-16 13:37:00', 'Oui, le logement se trouve à quelques minutes de la route principale. Je vous enverrai un repère avant le rendez-vous.'],
                ['tenant', '2026-12-18 17:45:00', 'Bonjour, je confirme que je serai disponible pour la visite prévue. Merci, à bientôt.'],
            ],
            tenantReadAt: '2026-12-16 14:00:00',
            ownerReadAt: '2026-12-16 14:00:00',
        );

        $this->seedConversation(
            tenant: $otherTenant,
            owner: $owner,
            listing: $this->availableListingFor($owner),
            key: 'marie-felix',
            messages: [
                ['tenant', '2026-12-02 08:20:00', 'Bonjour, votre appartement familial est-il encore disponible ?'],
                ['owner', '2026-12-02 12:40:00', 'Bonjour Marie, oui, il est disponible. Souhaitez-vous des précisions sur le logement ?'],
                ['tenant', '2026-12-06 09:05:00', 'Oui, pouvez-vous me confirmer le nombre de chambres et les commerces à proximité ?'],
                ['owner', '2026-12-06 15:30:00', 'Il dispose de deux chambres et les commerces sont accessibles à pied depuis la résidence.'],
                ['tenant', '2026-12-10 10:12:00', 'Merci. Je souhaiterais organiser une visite avant la fin de la semaine prochaine.'],
                ['owner', '2026-12-10 17:00:00', 'C’est possible. Vous pouvez envoyer une demande de visite avec le créneau qui vous convient.'],
                ['owner', '2026-12-15 08:40:00', 'Bonjour Marie, je voulais vérifier si vous aviez pu choisir un créneau pour la visite.'],
                ['tenant', '2026-12-17 18:25:00', 'Bonsoir, je suis disponible samedi matin. Je vais envoyer la demande depuis la fiche du logement.'],
            ],
            tenantReadAt: '2026-12-16 09:00:00',
            ownerReadAt: '2026-12-15 09:00:00',
        );

        $this->seedConversation(
            tenant: $tenant,
            owner: $otherOwner,
            listing: $this->availableListingFor($otherOwner),
            key: 'jean-demo-owner',
            messages: [
                ['tenant', '2026-12-03 10:05:00', 'Bonjour, je suis intéressé par votre maison familiale à Himbi. Est-elle toujours libre ?'],
                ['owner', '2026-12-04 08:50:00', 'Bonjour Jean, oui, le logement est actuellement disponible.'],
                ['tenant', '2026-12-07 14:15:00', 'Pouvez-vous me donner quelques informations sur l’accès et les pièces de la maison ?'],
                ['owner', '2026-12-08 09:35:00', 'La maison comprend plusieurs pièces et se trouve dans un quartier résidentiel bien desservi.'],
                ['tenant', '2026-12-11 11:00:00', 'Merci pour ces informations. J’aimerais la visiter pour mieux découvrir le quartier.'],
                ['owner', '2026-12-12 16:20:00', 'Avec plaisir. Faites une demande de visite en proposant une date qui vous convient.'],
                ['tenant', '2026-12-16 07:45:00', 'Je vais vérifier mon agenda et vous proposer un créneau dans la journée.'],
                ['owner', '2026-12-18 09:10:00', 'Très bien, je reste disponible. Vous pouvez aussi m’écrire ici si vous avez d’autres questions.'],
            ],
            tenantReadAt: '2026-12-16 08:00:00',
            ownerReadAt: '2026-12-17 08:00:00',
        );
    }

    private function seedConversation(
        User $tenant,
        User $owner,
        Listing $listing,
        string $key,
        array $messages,
        string $tenantReadAt,
        string $ownerReadAt,
    ): void {
        DB::transaction(function () use (
            $tenant,
            $owner,
            $listing,
            $key,
            $messages,
            $tenantReadAt,
            $ownerReadAt,
        ): void {
            $firstMessageAt = CarbonImmutable::parse($messages[0][1]);
            $conversation = Conversation::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'owner_id' => $owner->id,
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'context_listing_id' => $listing->id,
                ],
            );

            if ($conversation->context_visit_id === null) {
                $conversation->context_listing_id = $listing->id;
            }
            $conversation->created_at = $firstMessageAt;
            $conversation->save();

            foreach ([$tenant->id, $owner->id] as $userId) {
                ConversationParticipant::query()->firstOrCreate(
                    [
                        'conversation_id' => $conversation->id,
                        'user_id' => $userId,
                    ],
                    ['joined_at' => $firstMessageAt],
                );
            }

            $lastMessage = null;
            foreach ($messages as $index => [$senderRole, $createdAt, $body]) {
                $sender = $senderRole === 'owner' ? $owner : $tenant;
                $idempotencyKey = $this->fixtureUuid($key.':key:'.$index);
                $message = Message::query()->firstOrCreate(
                    [
                        'conversation_id' => $conversation->id,
                        'sender_id' => $sender->id,
                        'idempotency_key' => $idempotencyKey,
                    ],
                    [
                        'uuid' => $this->fixtureUuid($key.':message:'.$index),
                        'body' => $body,
                        'listing_id' => $listing->id,
                        'message_type' => 'text',
                    ],
                );
                $message->forceFill([
                    'body' => $body,
                    'listing_id' => $listing->id,
                    'created_at' => CarbonImmutable::parse($createdAt),
                    'updated_at' => CarbonImmutable::parse($createdAt),
                ])->save();
                $lastMessage = $message;
            }

            if ($lastMessage) {
                $conversation->forceFill([
                    'last_message_id' => $lastMessage->id,
                    'last_message_at' => $lastMessage->created_at,
                    'updated_at' => $lastMessage->created_at,
                ])->save();
            }

            $conversation->participants()->where('user_id', $tenant->id)->update([
                'joined_at' => $firstMessageAt,
                'is_archived' => false,
                'is_muted' => false,
                'last_read_at' => CarbonImmutable::parse($tenantReadAt),
            ]);
            $conversation->participants()->where('user_id', $owner->id)->update([
                'joined_at' => $firstMessageAt,
                'is_archived' => false,
                'is_muted' => false,
                'last_read_at' => CarbonImmutable::parse($ownerReadAt),
            ]);
        });
    }

    private function activeUserWithRole(string $email, string $role): User
    {
        $user = User::query()->with('roles')->where('email', $email)->first();
        if (! $user || ! $user->is_active || ! $user->roles->contains('name', $role)) {
            throw new RuntimeException("Le compte local actif {$email} avec le rôle {$role} est requis.");
        }

        return $user;
    }

    private function availableListingFor(User $owner, ?int $preferredId = null): Listing
    {
        $listing = Listing::query()
            ->where('owner_id', $owner->id)
            ->where('status', 'published')
            ->where('availability_status', 'available')
            ->when($preferredId, fn ($query) => $query->where('id', $preferredId))
            ->orderBy('id')
            ->first();

        if (! $listing) {
            throw new RuntimeException("Aucun logement publié et disponible pour le propriétaire {$owner->email}.");
        }

        return $listing;
    }

    private function fixtureUuid(string $name): string
    {
        $hex = substr(hash('sha256', 'logefacile-demo-message:'.$name), 0, 32);
        $hex[12] = '5';
        $hex[16] = 'a';

        return implode('-', [
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        ]);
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
                'Les conversations de démonstration sont réservées à la base MySQL locale logefacile_db.',
            );
        }
    }
}
