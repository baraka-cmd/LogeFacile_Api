<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\GoogleLinkRequest;
use App\Http\Requests\Api\Auth\GoogleLoginRequest;
use App\Http\Resources\Api\Auth\UserResource;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\User\Role;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\GoogleAuthProviderUnavailableException;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class GoogleAuthController extends Controller
{
    public function login(
        GoogleLoginRequest $request,
        GoogleIdTokenVerifier $verifier,
        AuthSessionService $sessions,
        NotificationService $notifications,
    ): JsonResponse {
        try {
            $identity = $verifier->verify($request->string('id_token')->toString());
            if (($identity['email_verified'] ?? false) !== true) {
                return $this->error('L’adresse email du compte Google doit être vérifiée.', 'GOOGLE_EMAIL_UNVERIFIED', 401);
            }
            if (! $this->claimTokenOnce($request->string('id_token')->toString())) {
                return $this->error('Ce jeton Google a déjà été utilisé. Recommencez la connexion.', 'GOOGLE_TOKEN_REPLAY', 401);
            }

            $result = DB::transaction(function () use ($identity, $request, $sessions): array {
                $socialAccount = SocialAccount::query()
                    ->where('provider', 'google')
                    ->where('provider_user_id', $identity['sub'])
                    ->first();

                if ($socialAccount) {
                    $user = $socialAccount->user;
                    if (! $user) {
                        return ['error' => 'GOOGLE_ACCOUNT_UNAVAILABLE', 'status' => 403];
                    }
                    $user->restoreExpiredSuspension();
                    if (! $user->canAccessApplication()) {
                        return ['error' => 'ACCOUNT_INACTIVE', 'status' => 403];
                    }
                    $user->update(['last_login_at' => now()]);
                } else {
                    if ($request->string('intent')->toString() !== 'register') {
                        return ['error' => 'GOOGLE_ACCOUNT_NOT_FOUND', 'status' => 404];
                    }

                    // A verified matching email is not enough to take over or link an
                    // existing LogeFacile account. The user must sign in first.
                    if (User::withTrashed()->where('email', $identity['email'])->exists()) {
                        return ['error' => 'GOOGLE_LINK_REQUIRED', 'status' => 409];
                    }

                    $accountType = $request->string('account_type')->toString();
                    if (! in_array($accountType, ['owner', 'tenant'], true)) {
                        return ['error' => 'INVALID_PUBLIC_ROLE', 'status' => 422];
                    }

                    $displayName = trim((string) ($identity['name'] ?? ''));
                    if ($displayName === '') {
                        $displayName = Str::before($identity['email'], '@');
                    }

                    $user = User::create([
                        'name' => Str::limit($displayName, 255, ''),
                        'email' => $identity['email'],
                        'password' => Hash::make(Str::random(64)),
                        'email_verified_at' => now(),
                    ]);

                    [$firstName, $lastName] = $this->splitName($displayName);
                    $user->profile()->create([
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'language' => 'fr',
                        'currency' => 'FCFA',
                    ]);

                    $role = Role::query()->where('name', $accountType)->where('is_active', true)->first();
                    if (! $role) {
                        throw new \RuntimeException('Public account role is not configured.');
                    }
                    $user->roles()->attach($role->id);

                    SocialAccount::create([
                        'user_id' => $user->id,
                        'provider' => 'google',
                        'provider_user_id' => $identity['sub'],
                        'email' => $identity['email'],
                    ]);
                }

                $session = $sessions->issue($user, $request, remember: true);
                $user->load('profile', 'roles.permissions');

                return [
                    'user' => $user,
                    'token' => $session['token'],
                    'refreshToken' => $session['refreshToken'],
                    'created' => ! $socialAccount,
                ];
            });

            if (isset($result['error'])) {
                return match ($result['error']) {
                    'GOOGLE_ACCOUNT_NOT_FOUND' => $this->error(
                        'Aucun compte LogeFacile n’est associé à ce compte Google. Inscrivez-vous comme propriétaire ou locataire.',
                        $result['error'],
                        $result['status'],
                    ),
                    'GOOGLE_LINK_REQUIRED' => $this->error(
                        'Un compte LogeFacile existe déjà pour cette adresse. Connectez-vous à ce compte, puis associez Google dans les paramètres de sécurité.',
                        $result['error'],
                        $result['status'],
                    ),
                    'INVALID_PUBLIC_ROLE' => $this->error('Le type de compte est invalide.', $result['error'], $result['status']),
                    default => $this->error('Ce compte ne peut pas ouvrir de session.', $result['error'], $result['status']),
                };
            }

            if ($result['created']) {
                try {
                    $notifications->notifyAccountRegistered($result['user']);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return response()->json([
                'success' => true,
                'message' => $result['created'] ? 'Inscription réussie' : 'Connexion réussie',
                'data' => [
                    'user' => new UserResource($result['user']),
                    'token' => $result['token'],
                    'refresh_token' => $result['refreshToken']->token,
                    'expires_at' => now()->addMinutes((int) config('sanctum.expiration', 1440))->toISOString(),
                ],
            ], $result['created'] ? 201 : 200);
        } catch (Throwable $exception) {
            if (str_contains($exception->getMessage(), 'not configured')) {
                report($exception);
            }

            if ($exception instanceof GoogleAuthProviderUnavailableException) {
                return $this->error(
                    'La vérification Google est temporairement indisponible. Réessayez dans un instant.',
                    'GOOGLE_PROVIDER_UNAVAILABLE',
                    503,
                );
            }

            return $this->error(
                $exception instanceof \RuntimeException && str_contains($exception->getMessage(), 'not configured')
                    ? 'La connexion Google n’est pas configurée sur le serveur.'
                    : 'Le jeton Google est invalide ou ne peut pas être vérifié. Réessayez.',
                $exception instanceof \RuntimeException && str_contains($exception->getMessage(), 'not configured')
                    ? 'GOOGLE_AUTH_NOT_CONFIGURED'
                    : 'GOOGLE_TOKEN_INVALID',
                $exception instanceof \RuntimeException && str_contains($exception->getMessage(), 'not configured') ? 503 : 401,
            );
        }
    }

    public function link(
        GoogleLinkRequest $request,
        GoogleIdTokenVerifier $verifier,
    ): JsonResponse {
        try {
            $idToken = $request->string('id_token')->toString();
            $identity = $verifier->verify($idToken);
            if (($identity['email_verified'] ?? false) !== true) {
                return $this->error('L’adresse email du compte Google doit être vérifiée.', 'GOOGLE_EMAIL_UNVERIFIED', 401);
            }
            if (! $this->claimTokenOnce($idToken)) {
                return $this->error('Ce jeton Google a déjà été utilisé. Recommencez la liaison.', 'GOOGLE_TOKEN_REPLAY', 401);
            }

            $user = $request->user();
            $existingIdentity = SocialAccount::query()
                ->where('provider', 'google')
                ->where('provider_user_id', $identity['sub'])
                ->first();

            if ($existingIdentity && $existingIdentity->user_id !== $user->id) {
                return $this->error('Ce compte Google est déjà associé à un autre compte LogeFacile.', 'GOOGLE_ALREADY_LINKED', 409);
            }

            $currentGoogleIdentity = $user->socialAccounts()->where('provider', 'google')->first();
            if ($currentGoogleIdentity && $currentGoogleIdentity->provider_user_id !== $identity['sub']) {
                return $this->error('Un autre compte Google est déjà associé à ce compte LogeFacile.', 'GOOGLE_IDENTITY_CONFLICT', 409);
            }

            if (! $existingIdentity) {
                $user->socialAccounts()->create([
                    'provider' => 'google',
                    'provider_user_id' => $identity['sub'],
                    'email' => $identity['email'],
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Le compte Google a été associé à votre compte LogeFacile.',
                'data' => ['provider' => 'google', 'email' => $identity['email']],
            ]);
        } catch (Throwable $exception) {
            return $this->error(
                'Le jeton Google est invalide ou ne peut pas être vérifié. Réessayez.',
                'GOOGLE_TOKEN_INVALID',
                401,
            );
        }
    }

    private function claimTokenOnce(string $idToken): bool
    {
        return Cache::add(
            'google-id-token-used:'.hash('sha256', $idToken),
            true,
            now()->addMinutes(10),
        );
    }

    /** @return array{string, string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    private function error(string $message, string $code, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code], $status);
    }
}
