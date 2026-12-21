<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'title' => 'Conditions ShopPro',
            'slug' => 'conditions-shoppro',
            'type' => 'terms_conditions',
            'content' => '<p>Version initiale.</p>',
            'version' => '1.0',
        ])->assertCreated()->json('data');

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
            'title' => 'Conditions ShopPro',
            'slug' => 'conditions-shoppro',
            'type' => 'terms_conditions',
            'content' => '<script>alert(1)</script><p>Nouvelle version.</p>',
            'version' => '1.1',
        ])->assertOk()
            ->assertJsonPath('data.draft.content', '<p>Nouvelle version.</p>');

        $this->getJson('/api/v1/legal/document/type/terms_conditions')
            ->assertOk()
            ->assertJsonPath('data.version', '1.0')
            ->assertJsonPath('data.content', '<p>Version initiale.</p>');

        $client = $this->createClient();
        Sanctum::actingAs($client);
        $this->postJson("/api/v1/legal/documents/{$document['id']}/accept", [
            'context' => 'checkout',
        ])->assertOk()
            ->assertJsonPath('data.version', '1.0');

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

    public function test_faq_publication_requires_a_publish_permission_and_respects_audience(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $category = $this->postJson('/api/v1/admin/faq-categories', [
            'name' => 'Commandes',
            'slug' => 'commandes',
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/faq-categories/{$category['id']}/publish")
            ->assertOk();

        $manager = $this->createStaff(['admin.faq.manage']);
        Sanctum::actingAs($manager);
        $faq = $this->postJson('/api/v1/admin/faqs', [
            'faq_category_id' => $category['id'],
            'question' => 'Comment suivre ma commande ?',
            'answer' => 'Depuis la page Mes commandes.',
            'audience' => 'client',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/admin/faqs/{$faq['id']}/publish")
            ->assertForbidden();
        $this->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonMissing(['question' => 'Comment suivre ma commande ?']);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/faqs/{$faq['id']}/publish")
            ->assertOk();
        $this->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonMissing(['question' => 'Comment suivre ma commande ?']);

        Sanctum::actingAs($this->createClient());
        $this->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonFragment(['question' => 'Comment suivre ma commande ?'])
            ->assertJsonPath('data.0.category.name', 'Commandes');
    }

    public function test_faq_admin_endpoint_applies_server_side_search_audience_and_pagination(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $category = $this->postJson('/api/v1/admin/faq-categories', [
            'name' => 'Logement',
            'slug' => 'logement',
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/faq-categories/{$category['id']}/publish")
            ->assertOk();

        foreach ([
            ['Question locataire Alpha', 'tenant'],
            ['Question propriétaire Beta', 'owner'],
            ['Question commune Gamma', 'all'],
        ] as [$question, $audience]) {
            $this->postJson('/api/v1/admin/faqs', [
                'faq_category_id' => $category['id'],
                'question' => $question,
                'answer' => 'Réponse de test.',
                'audience' => $audience,
            ])->assertCreated();
        }

        $this->getJson('/api/v1/admin/faqs?audience=tenant&search=Alpha&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.audience', 'tenant')
            ->assertJsonPath('data.data.0.question', 'Question locataire Alpha');

        $this->getJson('/api/v1/admin/faqs?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('data.current_page', 2)
            ->assertJsonPath('data.last_page', 2)
            ->assertJsonCount(1, 'data.data');
    }

    public function test_real_estate_legal_document_types_are_supported(): void
    {
        Sanctum::actingAs($this->createAdmin());

        $this->postJson('/api/v1/admin/legal-documents', [
            'title' => 'Règles des visites',
            'slug' => 'regles-visites',
            'type' => 'visit_rules',
            'content' => '<p>Contenu à valider avant publication.</p>',
            'version' => '1.0',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'visit_rules');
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
