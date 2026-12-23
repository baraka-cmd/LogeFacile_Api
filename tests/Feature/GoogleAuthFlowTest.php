<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\User\Role;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class GoogleAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['tenant', 'owner'] as $roleName) {
            Role::create([
                'name' => $roleName,
                'display_name' => $roleName,
                'is_active' => true,
                'is_system' => true,
            ]);
        }
        $this->mock(NotificationService::class, function ($mock): void {
            $mock->shouldReceive('notifyAccountRegistered')->zeroOrMoreTimes();
        });
    }

    public function test_google_registration_issues_the_normal_logefacile_session_for_owner(): void
    {
        $this->useGoogleIdentity('google-owner-token', [
            'sub' => 'google-sub-owner-123',
            'email' => 'owner@gmail.com',
            'email_verified' => true,
            'name' => 'Marie Owner',
            'iat' => now()->timestamp,
        ]);

        $response = $this->postJson('/api/v1/auth/google', [
            'id_token' => 'google-owner-token',
            'intent' => 'register',
            'account_type' => 'owner',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'owner@gmail.com')
            ->assertJsonPath('data.user.roles.0.name', 'owner')
            ->assertJsonPath('data.token', fn ($token) => is_string($token) && $token !== '')
            ->assertJsonPath('data.refresh_token', fn ($token) => is_string($token) && $token !== '');

        $user = User::where('email', 'owner@gmail.com')->firstOrFail();
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-sub-owner-123',
        ]);
        $this->assertDatabaseHas('refresh_tokens', [
            'user_id' => $user->id,
            'family_id' => RefreshToken::where('user_id', $user->id)->value('family_id'),
        ]);
    }

    public function test_google_login_uses_existing_subject_and_does_not_create_a_second_user(): void
    {
        $user = User::factory()->create(['email' => 'tenant@gmail.com']);
        $user->profile()->create();
        $user->roles()->attach(Role::where('name', 'tenant')->value('id'));
        $user->socialAccounts()->create([
            'provider' => 'google',
            'provider_user_id' => 'google-sub-tenant-456',
            'email' => 'tenant@gmail.com',
        ]);
        $this->useGoogleIdentity('google-login-token', [
            'sub' => 'google-sub-tenant-456',
            'email' => 'tenant@gmail.com',
            'email_verified' => true,
            'name' => 'Tenant',
            'iat' => now()->timestamp,
        ]);

        $this->postJson('/api/v1/auth/google', [
            'id_token' => 'google-login-token',
            'intent' => 'login',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.roles.0.name', 'tenant');

        $this->assertSame(1, User::where('email', 'tenant@gmail.com')->count());
    }

    public function test_google_login_does_not_auto_link_a_matching_email(): void
    {
        User::factory()->create(['email' => 'existing@gmail.com']);
        $this->useGoogleIdentity('matching-email-token', [
            'sub' => 'google-sub-existing',
            'email' => 'existing@gmail.com',
            'email_verified' => true,
            'name' => 'Existing User',
            'iat' => now()->timestamp,
        ]);

        $this->postJson('/api/v1/auth/google', [
            'id_token' => 'matching-email-token',
            'intent' => 'register',
            'account_type' => 'tenant',
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'GOOGLE_LINK_REQUIRED');

        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_login_mode_does_not_create_unknown_accounts(): void
    {
        $this->useGoogleIdentity('unknown-login-token', [
            'sub' => 'google-sub-unknown',
            'email' => 'unknown@gmail.com',
            'email_verified' => true,
            'name' => 'Unknown User',
            'iat' => now()->timestamp,
        ]);

        $this->postJson('/api/v1/auth/google', [
            'id_token' => 'unknown-login-token',
            'intent' => 'login',
        ])
            ->assertNotFound()
            ->assertJsonPath('code', 'GOOGLE_ACCOUNT_NOT_FOUND');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_registration_rejects_admin_role_and_unverified_tokens(): void
    {
        $this->postJson('/api/v1/auth/google', [
            'id_token' => 'unused-admin-token',
            'intent' => 'register',
            'account_type' => 'admin',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_type']);

        $this->useGoogleIdentity('unverified-google-token', [
            'sub' => 'google-sub-unverified',
            'email' => 'unverified@gmail.com',
            'email_verified' => false,
            'name' => 'Unverified User',
            'iat' => now()->timestamp,
        ]);
        $this->postJson('/api/v1/auth/google', [
            'id_token' => 'unverified-google-token',
            'intent' => 'register',
            'account_type' => 'tenant',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_id_token_is_single_use_and_cannot_be_replayed(): void
    {
        $this->useGoogleIdentity('one-use-google-token', [
            'sub' => 'google-sub-one-use',
            'email' => 'one-use@gmail.com',
            'email_verified' => true,
            'name' => 'One Use',
            'iat' => now()->timestamp,
        ], 2);
        $payload = [
            'id_token' => 'one-use-google-token',
            'intent' => 'register',
            'account_type' => 'tenant',
        ];

        $this->postJson('/api/v1/auth/google', $payload)->assertCreated();
        $this->postJson('/api/v1/auth/google', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('code', 'GOOGLE_TOKEN_REPLAY');
    }

    public function test_authenticated_user_can_link_google_without_changing_logefacile_id(): void
    {
        $user = User::factory()->create(['email' => 'owner@logefacile.test']);
        $user->profile()->create();
        $user->roles()->attach(Role::where('name', 'owner')->value('id'));
        $this->useGoogleIdentity('link-google-token', [
            'sub' => 'google-sub-link',
            'email' => 'different-google@gmail.com',
            'email_verified' => true,
            'name' => 'Google Name',
            'iat' => now()->timestamp,
        ]);

        $this->postJson('/api/v1/auth/google/link', ['id_token' => 'link-google-token'])
            ->assertUnauthorized();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/google/link', ['id_token' => 'link-google-token'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider_user_id' => 'google-sub-link',
        ]);
        $this->assertSame($user->id, SocialAccount::where('provider_user_id', 'google-sub-link')->value('user_id'));
    }

    public function test_reuse_of_rotated_refresh_token_revokes_its_whole_session_family(): void
    {
        $user = User::factory()->create(['email' => 'refresh@example.com', 'password' => 'SecretPass9!']);
        $user->profile()->create();
        $user->roles()->attach(Role::where('name', 'tenant')->value('id'));

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'refresh@example.com',
            'password' => 'SecretPass9!',
            'remember_me' => true,
        ])->assertOk();
        $oldRefreshToken = $login->json('data.refresh_token');

        $rotation = $this->postJson('/api/v1/auth/refresh-token', [
            'refresh_token' => $oldRefreshToken,
        ])->assertOk();
        $newRefreshToken = $rotation->json('data.refresh_token');
        $newAccessToken = $rotation->json('data.token');

        $this->postJson('/api/v1/auth/refresh-token', [
            'refresh_token' => $oldRefreshToken,
        ])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'REFRESH_TOKEN_REUSE_DETECTED');

        $this->withHeader('Authorization', 'Bearer '.$newAccessToken)
            ->getJson('/api/v1/auth/profile')
            ->assertUnauthorized();
        $this->assertDatabaseMissing('refresh_tokens', [
            'token' => $newRefreshToken,
            'is_active' => true,
            'is_revoked' => false,
        ]);
    }

    public function test_logout_without_client_refresh_token_revokes_the_current_linked_refresh_token(): void
    {
        $user = User::factory()->create(['email' => 'logout@example.com', 'password' => 'SecretPass9!']);
        $user->profile()->create();
        $user->roles()->attach(Role::where('name', 'tenant')->value('id'));
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'logout@example.com',
            'password' => 'SecretPass9!',
            'remember_me' => true,
        ])->assertOk();
        $refreshToken = $login->json('data.refresh_token');

        $this->withHeader('Authorization', 'Bearer '.$login->json('data.token'))
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseHas('refresh_tokens', [
            'token' => $refreshToken,
            'is_active' => false,
            'is_revoked' => true,
        ]);
    }

    /** @param array<string, mixed> $claims */
    private function useGoogleIdentity(string $idToken, array $claims, int $expectedCalls = 1): void
    {
        Cache::forget('google-id-token-used:'.hash('sha256', $idToken));
        $verifier = Mockery::mock(GoogleIdTokenVerifier::class);
        $verifier->shouldReceive('verify')->times($expectedCalls)->with($idToken)->andReturn($claims);
        $this->app->instance(GoogleIdTokenVerifier::class, $verifier);
    }
}
