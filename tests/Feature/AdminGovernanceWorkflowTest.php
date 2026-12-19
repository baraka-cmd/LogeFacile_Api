<?php

namespace Tests\Feature;

use App\Models\Legal\LegalDocument;
use App\Models\User;
use App\Services\NotificationService;
use Database\Seeders\LegalDocumentsSeeder;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminGovernanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_permission_catalog_includes_current_real_estate_navigation_capabilities(): void
    {
        foreach ([
            'admin.listings.view',
            'admin.listings.manage',
            'admin.banners.view',
            'admin.banners.manage',
            'admin.legal.approve',
        ] as $name) {
            Permission::firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'group' => 'admin',
                    'action' => 'manage',
                    'is_active' => true,
                ]
            );
        }

        Sanctum::actingAs($this->createAdmin());

        $response = $this->getJson('/api/v1/admin/access/permissions')
            ->assertOk();

        foreach ([
            'admin.listings.view',
            'admin.listings.manage',
            'admin.banners.view',
            'admin.banners.manage',
            'admin.legal.approve',
        ] as $name) {
            $response->assertJsonFragment(['name' => $name]);
        }
    }

    public function test_content_reader_can_view_faq_and_legal_documents_without_mutation_rights(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.content.view']));

        $this->getJson('/api/v1/admin/faqs')->assertOk();
        $this->getJson('/api/v1/admin/faq-categories')->assertOk();
        $this->getJson('/api/v1/admin/legal-documents')->assertOk();

        $this->postJson('/api/v1/admin/faq-categories', [
            'name' => 'Lecture seule',
            'slug' => 'lecture-seule',
        ])->assertForbidden();

        $this->postJson('/api/v1/admin/legal-documents', [
            'title' => 'Document en lecture seule',
            'slug' => 'document-lecture-seule',
            'type' => 'terms_conditions',
            'content' => '<p>Contenu de test.</p>',
            'version' => '1.0',
        ])->assertForbidden();
    }

    public function test_legal_draft_keeps_public_version_until_publish_and_acceptance_is_versioned(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $document = $this->postJson('/api/v1/admin/legal-documents', [
            'title' => 'Conditions LogeFacile',
            'slug' => 'conditions-logefacile',
            'type' => 'terms_conditions',
            'content' => '<p>Version initiale.</p>',
            'version' => '1.0',
            'audience' => 'all',
            'requires_acceptance' => true,
        ])->assertCreated()->json('data');

        $this->getJson('/api/v1/admin/legal-documents')
            ->assertOk()
            ->assertJsonPath('data.data.0.requires_acceptance', true);

        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/submit-review")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review');
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/publish")
            ->assertOk()
            ->assertJsonPath('data.version', '1.0');

        $this->putJson("/api/v1/admin/legal-documents/{$document['id']}", [
            'title' => 'Conditions LogeFacile',
            'slug' => 'conditions-logefacile',
            'type' => 'terms_conditions',
            'content' => '<script>alert(1)</script><p>Nouvelle version.</p>',
            'version' => '1.1',
        ])->assertOk()
            ->assertJsonPath('data.draft.content', '<p>Nouvelle version.</p>');

        $this->getJson('/api/v1/legal/document/type/terms_conditions')
            ->assertOk()
            ->assertJsonPath('data.version', '1.0')
            ->assertJsonPath('data.content', '<p>Version initiale.</p>')
            ->assertJsonPath('data.requires_acceptance', true);

        $client = $this->createClient();
        Sanctum::actingAs($client);
        $this->postJson("/api/v1/legal/documents/{$document['id']}/accept", [
            'context' => 'checkout',
        ])->assertOk()
            ->assertJsonPath('data.version', '1.0');
        $this->getJson('/api/v1/legal/document/type/terms_conditions')
            ->assertOk()
            ->assertJsonPath('data.is_accepted', true);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/submit-review")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review');
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/publish")
            ->assertOk()
            ->assertJsonPath('data.version', '1.1');

        $this->getJson('/api/v1/legal/document/type/terms_conditions')
            ->assertOk()
            ->assertJsonPath('data.version', '1.1')
            ->assertJsonPath('data.requires_acceptance', true);

        Sanctum::actingAs($client);
        $this->postJson("/api/v1/legal/documents/{$document['id']}/accept")
            ->assertOk()
            ->assertJsonPath('data.version', '1.1');

        $this->assertDatabaseCount('legal_document_acceptances', 2);
    }

    public function test_legal_review_requires_approval_permission_before_publication(): void
    {
        $editor = $this->createStaff(['admin.legal.manage']);
        Sanctum::actingAs($editor);
        $document = $this->postJson('/api/v1/admin/legal-documents', [
            'title' => 'Politique de livraison',
            'slug' => 'politique-livraison-review',
            'type' => 'shipping_policy',
            'content' => '<p>Délais de livraison.</p>',
            'version' => '1.0',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/submit-review")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review');
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/approve")
            ->assertForbidden();
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/publish")
            ->assertForbidden();

        $reviewer = $this->createStaff([
            'admin.legal.approve',
            'admin.legal.publish',
        ]);
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/publish")
            ->assertOk()
            ->assertJsonPath('data.version', '1.0');
    }

    public function test_faq_categories_can_be_reordered_with_an_audit_record(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $first = $this->postJson('/api/v1/admin/faq-categories', [
            'name' => 'Compte',
            'slug' => 'compte-reorder',
        ])->assertCreated()->json('data');
        $second = $this->postJson('/api/v1/admin/faq-categories', [
            'name' => 'Livraison',
            'slug' => 'livraison-reorder',
        ])->assertCreated()->json('data');

        $this->putJson('/api/v1/admin/faq-categories/reorder', [
            'items' => [
                ['id' => $second['id'], 'sort_order' => 1],
                ['id' => $first['id'], 'sort_order' => 2],
            ],
        ])->assertOk();

        $this->getJson('/api/v1/admin/faq-categories')
            ->assertOk()
            ->assertJsonPath('data.0.id', $second['id'])
            ->assertJsonPath('data.1.id', $first['id']);
        $this->assertDatabaseHas('admin_logs', [
            'action' => 'reorder_faq_categories',
            'is_successful' => true,
        ]);
    }

    public function test_legal_reviewer_can_request_corrections_and_editor_can_resubmit(): void
    {
        $editor = $this->createStaff(['admin.legal.manage']);
        Sanctum::actingAs($editor);
        $document = $this->postJson('/api/v1/admin/legal-documents', [
            'title' => 'Règles de publication des annonces',
            'slug' => 'regles-publication-annonces-corrections',
            'type' => 'listing_rules',
            'content' => '<p>Version à réviser.</p>',
            'version' => '1.0',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/submit-review")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review');

        $reviewer = $this->createStaff(['admin.legal.approve']);
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/request-changes", [
            'reason' => 'Préciser les justificatifs acceptés.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.review_note', 'Préciser les justificatifs acceptés.');

        $resubmitter = $this->createStaff(['admin.legal.manage']);
        auth()->forgetGuards();
        Sanctum::actingAs($resubmitter);
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/submit-review")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review')
            ->assertJsonPath('data.review_note', null);
    }

    public function test_legal_seeder_does_not_overwrite_an_existing_published_document(): void
    {
        $document = LegalDocument::create([
            'title' => 'Conditions personnalisées',
            'slug' => 'conditions-utilisation',
            'type' => 'terms_conditions',
            'content' => '<p>Contenu validé par l’administration.</p>',
            'version' => '9.9.0',
            'published_at' => now()->subDays(2),
            'effective_at' => now()->subDays(2),
            'audience' => 'all',
            'requires_acceptance' => false,
            'is_active' => true,
            'status' => 'published',
        ]);

        (new LegalDocumentsSeeder)->run();

        $this->assertSame(
            '<p>Contenu validé par l’administration.</p>',
            $document->fresh()->content,
        );
        $this->assertSame('9.9.0', $document->fresh()->version);
        $this->assertDatabaseHas('legal_document_versions', [
            'legal_document_id' => $document->id,
            'version' => '9.9.0',
            'status' => 'published',
        ]);
    }

    public function test_legal_publication_time_is_distinct_from_effective_time(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $document = $this->postJson('/api/v1/admin/legal-documents', [
            'title' => 'Règles relatives aux visites',
            'slug' => 'regles-visites',
            'type' => 'visit_rules',
            'content' => '<p>Les demandes de visite suivent le parcours prévu.</p>',
            'version' => '1.0',
            'audience' => 'all',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/submit-review")
            ->assertOk();
        $reviewer = $this->createStaff(['admin.legal.approve', 'admin.legal.publish']);
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/approve")
            ->assertOk();

        $effectiveAt = now()->addDays(3)->startOfDay();
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/publish", [
            'effective_at' => $effectiveAt->toIso8601String(),
        ])->assertAccepted();

        $version = DB::table('legal_document_versions')
            ->where('legal_document_id', $document['id'])
            ->where('version', '1.0')
            ->first();
        $this->assertNull($version->published_at);
        $this->assertNotNull($version->effective_at);
        $this->assertTrue(
            now()->lt(Carbon::parse($version->effective_at))
        );

        auth()->forgetGuards();
        $this->getJson('/api/v1/legal/document/type/visit_rules')->assertNotFound();

        $this->travelTo($effectiveAt->copy()->addMinute());
        $this->getJson('/api/v1/legal/document/type/visit_rules')
            ->assertOk()
            ->assertJsonPath('data.version', '1.0');

        $activatedVersion = DB::table('legal_document_versions')
            ->where('legal_document_id', $document['id'])
            ->where('version', '1.0')
            ->first();
        $this->assertNotNull($activatedVersion->published_at);
        $this->assertTrue(
            Carbon::parse($activatedVersion->published_at)
                ->equalTo($effectiveAt->copy()->addMinute())
        );
        $this->assertTrue(
            Carbon::parse($activatedVersion->effective_at)
                ->equalTo($effectiveAt)
        );

        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $reviewer->id,
            'action' => 'activate_scheduled_legal_document',
            'module' => 'legal',
            'is_successful' => true,
        ]);
        $this->travelBack();
    }

    public function test_published_legal_document_notifies_only_matching_audience_once(): void
    {
        $tenant = $this->createClient();
        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            ['display_name' => 'Propriétaire', 'level' => 20, 'is_active' => true, 'is_system' => true]
        );
        $owner = $this->createUser('legal-owner');
        $owner->roles()->attach($ownerRole->id);

        $document = LegalDocument::query()->create([
            'title' => 'Conditions de publication',
            'slug' => 'conditions-publication-notification',
            'type' => 'listing_rules',
            'content' => '<p>Règles de publication.</p>',
            'version' => '1.0',
            'audience' => 'tenant',
            'requires_acceptance' => true,
            'is_active' => true,
            'status' => 'published',
            'published_at' => now(),
            'effective_at' => now(),
        ]);

        $service = app(NotificationService::class);
        $service->notifyLegalDocumentPublished($document);
        $service->notifyLegalDocumentPublished($document);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $tenant->id,
            'type' => 'system',
            'target_type' => 'legal_document',
            'target_id' => (string) $document->id,
            'deduplication_key' => 'legal-document:'.$document->id.':version:1.0',
        ]);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $owner->id,
            'type' => 'legal_document_published',
            'target_id' => (string) $document->id,
        ]);
        $notification = DB::table('notifications')
            ->where('user_id', $tenant->id)
            ->where('deduplication_key', 'legal-document:'.$document->id.':version:1.0')
            ->first();
        $this->assertSame(
            'legal_document_published',
            json_decode($notification->data, true)['event'] ?? null
        );
        $this->assertSame(
            1,
            DB::table('notifications')
                ->where('user_id', $tenant->id)
                ->where('deduplication_key', 'legal-document:'.$document->id.':version:1.0')
                ->count()
        );
    }

    public function test_public_legal_documents_are_filtered_by_authenticated_audience(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $document = $this->postJson('/api/v1/admin/legal-documents', [
            'title' => 'Politique de vérification des propriétaires',
            'slug' => 'politique-verification-proprietaires',
            'type' => 'owner_verification_policy',
            'content' => '<p>Les propriétaires doivent fournir les informations demandées.</p>',
            'version' => '1.0',
            'audience' => 'owner',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/submit-review")
            ->assertOk();
        $reviewer = $this->createStaff(['admin.legal.approve', 'admin.legal.publish']);
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/approve")
            ->assertOk();
        $this->postJson("/api/v1/admin/legal-documents/{$document['id']}/publish")
            ->assertOk();

        $this->getJson('/api/v1/admin/legal-documents')
            ->assertOk()
            ->assertJsonPath('data.data.0.audience', 'owner');

        auth()->forgetGuards();
        $this->getJson('/api/v1/legal/document/type/owner_verification_policy')
            ->assertNotFound();

        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            [
                'display_name' => 'Propriétaire',
                'level' => 20,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $owner = $this->createUser('legal-owner');
        $owner->roles()->attach($ownerRole);
        auth()->forgetGuards();
        $ownerToken = $owner->createToken('legal-owner-audience-test')->plainTextToken;
        $this->withToken($ownerToken)->getJson('/api/v1/legal/document/type/owner_verification_policy')
            ->assertOk()
            ->assertJsonPath('data.audience', 'owner');

        auth()->forgetGuards();
        $tenant = $this->createClient();
        $tenantToken = $tenant->createToken('legal-tenant-audience-test')->plainTextToken;
        $this->withToken($tenantToken)->getJson('/api/v1/legal/document/type/owner_verification_policy')
            ->assertNotFound();
    }

    public function test_faq_questions_can_be_reordered_with_audit_records(): void
    {
        Sanctum::actingAs($this->createAdmin());

        $category = $this->postJson('/api/v1/admin/faq-categories', [
            'name' => 'Aide LogeFacile',
            'slug' => 'aide-logefacile-reorder',
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/faq-categories/{$category['id']}/publish")
            ->assertOk();

        $first = $this->postJson('/api/v1/admin/faqs', [
            'faq_category_id' => $category['id'],
            'question' => 'Comment rechercher un logement ?',
            'answer' => 'Utilisez les filtres de recherche.',
            'audience' => 'all',
        ])->assertCreated()->json('data');
        $second = $this->postJson('/api/v1/admin/faqs', [
            'faq_category_id' => $category['id'],
            'question' => 'Comment demander une visite ?',
            'answer' => 'Ouvrez une annonce et demandez une visite.',
            'audience' => 'tenant',
        ])->assertCreated()->json('data');

        $this->putJson('/api/v1/admin/faqs/reorder', [
            'items' => [
                ['id' => $second['id'], 'sort_order' => 1],
                ['id' => $first['id'], 'sort_order' => 2],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('faqs', [
            'id' => $second['id'],
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('faqs', [
            'id' => $first['id'],
            'sort_order' => 2,
        ]);
        $this->assertDatabaseHas('admin_logs', [
            'action' => 'reorder_faq',
            'is_successful' => true,
        ]);
    }

    public function test_faq_publication_requires_a_publish_permission_and_respects_audience(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $category = $this->postJson('/api/v1/admin/faq-categories', [
            'name' => 'Visites',
            'slug' => 'visites',
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/faq-categories/{$category['id']}/publish")
            ->assertOk();

        $manager = $this->createStaff(['admin.faq.manage']);
        Sanctum::actingAs($manager);
        $faq = $this->postJson('/api/v1/admin/faqs', [
            'faq_category_id' => $category['id'],
            'question' => 'Comment demander une visite ?',
            'answer' => 'Ouvrez l’annonce du logement et utilisez le parcours de demande de visite proposé.',
            'audience' => 'client',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/admin/faqs/{$faq['id']}/publish")
            ->assertForbidden();
        $this->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonMissing(['question' => 'Comment demander une visite ?']);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/faqs/{$faq['id']}/publish")
            ->assertOk();
        $this->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonMissing(['question' => 'Comment demander une visite ?']);

        $client = $this->createClient();
        auth()->forgetGuards();
        $token = $client->createToken('faq-audience-test')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonFragment(['question' => 'Comment demander une visite ?'])
            ->assertJsonPath('data.0.category.name', 'Visites');
        $this->withToken($token)->getJson('/api/v1/faq-categories')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Visites']);
    }

    private function createAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            [
                'display_name' => 'Administrateur',
                'level' => 100,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $user = $this->createUser('admin-governance');
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createStaff(array $permissionNames): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $permissionIds = collect($permissionNames)->map(function (string $name) {
            return Permission::firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'group' => 'faq',
                    'action' => 'manage',
                    'is_active' => true,
                    'is_system' => true,
                ]
            )->id;
        });
        $role->permissions()->sync($permissionIds);
        $user = $this->createUser('faq-manager');
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createClient(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'client'],
            [
                'display_name' => 'Client',
                'level' => 10,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $user = $this->createUser('governance-client');
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createUser(string $prefix): User
    {
        return User::create([
            'name' => 'Test ' . $prefix,
            'email' => uniqid($prefix . '-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
    }
}
