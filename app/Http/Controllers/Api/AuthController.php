<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Http\Requests\Api\Auth\RegisterSellerRequest;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\Api\Auth\UpdateProfileRequest;
use App\Http\Requests\Api\Auth\UploadAvatarRequest;
use App\Http\Requests\Api\Auth\ChangePasswordRequest;
use App\Http\Requests\Api\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\Auth\ResetPasswordRequest;
use App\Http\Resources\Api\Auth\UserResource;
use App\Http\Resources\Api\Auth\AuthResource;
use App\Http\Resources\Api\Seller\SellerProfileResource;
use App\Models\User;
use App\Models\Admin\SecurityEvent;
use App\Models\User\UserProfile;
use App\Models\User\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use App\Models\RefreshToken;
use App\Services\Auth\SellerRegistrationService;
use App\Services\Media\MediaStorageService;
use Throwable;


class AuthController extends Controller
{
    /**
     * Inscription d'un nouvel utilisateur
     * 
     * @param RegisterRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(RegisterRequest $request)
    {
        try {
            $result = DB::transaction(function () use ($request) {
                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => Hash::make($request->password),
                ]);

                $user->profile()->create([
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'language' => 'fr',
                    'currency' => 'FCFA',
                ]);

                $roleName = $request->account_type === 'owner' ? 'owner' : 'tenant';
                $role = Role::query()->where('name', $roleName)->where('is_active', true)->firstOrFail();
                $user->roles()->attach($role->id);

                $token = $user->createAuthToken('auth_token');
                $refreshToken = RefreshToken::create([
                    'user_id' => $user->id,
                    'token' => RefreshToken::generateToken(),
                    'device_name' => $request->input('device_name', 'unknown'),
                    'device_type' => $request->input('device_type', 'mobile'),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'expires_at' => now()->addDays(30),
                    'is_active' => true,
                ]);

                $user->load('profile', 'roles.permissions');

                return compact('user', 'token', 'refreshToken');
            });

            return response()->json([
                'success' => true,
                'message' => 'Inscription réussie',
                'data' => [
                    'user' => new UserResource($result['user']),
                    'token' => $result['token'],
                    'refresh_token' => $result['refreshToken']->token,
                    'expires_at' => now()
                        ->addMinutes((int) config('sanctum.expiration', 1440))
                        ->toISOString(),
                ],
            ], 201);
        } catch (Throwable $exception) {
            Log::error('Échec de l’inscription client', [
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l’inscription. Veuillez réessayer.',
            ], 500);
        }
    }

    public function registerSeller(
        RegisterSellerRequest $request,
        SellerRegistrationService $registrationService
    ) {
        try {
            $result = $registrationService->register(
                $request->validated(),
                [
                    'id_document' => $request->file('id_document'),
                    'business_license' => $request->file('business_license'),
                ],
                $request->ip(),
                $request->userAgent()
            );

            return response()->json([
                'success' => true,
                'message' => 'Votre boutique a été créée.',
                'data' => [
                    'user' => new UserResource($result['user']),
                    'seller_profile' => new SellerProfileResource($result['seller_profile']),
                    'token' => $result['token'],
                    'refresh_token' => $result['refresh_token'],
                    'expires_at' => $result['expires_at'],
                ],
            ], 201);
        } catch (Throwable $exception) {
            Log::error('Échec de l’inscription vendeur', [
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création de la boutique. Veuillez réessayer.',
            ], 500);
        }
    }

    /**
     * Connexion d'un utilisateur
     * 
     * @param LoginRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(LoginRequest $request)
    {
        try {
            $user = User::where('email', $request->email)->first();

            if (!$user || !Hash::check($request->password, $user->password)) {
                if ($user && ($user->isAdmin() || $user->hasRole('admin_staff'))) {
                    SecurityEvent::create([
                        'user_id' => $user->id,
                        'event_type' => 'admin_login_failed',
                        'severity' => 'warning',
                        'description' => 'Échec de connexion à un compte administratif.',
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'url' => $request->fullUrl(),
                        'method' => $request->method(),
                        'metadata' => ['account_type' => 'admin'],
                        'created_at' => now(),
                    ]);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'Identifiants incorrects',
                    'errors' => [
                        'email' => ['Email ou mot de passe incorrect'],
                    ],
                ], 401);
            }

            $user->restoreExpiredSuspension();

            if (!$user->canAccessApplication()) {
                return response()->json([
                    'success' => false,
                    'message' => match ($user->account_status) {
                        'suspended' => 'Ce compte est temporairement suspendu.',
                        'banned' => 'Ce compte est banni.',
                        default => 'Ce compte est désactivé.',
                    },
                    'code' => match ($user->account_status) {
                        'suspended' => 'ACCOUNT_SUSPENDED',
                        'banned' => 'ACCOUNT_BANNED',
                        default => 'ACCOUNT_INACTIVE',
                    },
                ], 403);
            }

            $user->update(['last_login_at' => now()]);

            if (!$request->remember_me) {
                $user->tokens()->delete();
                RefreshToken::where('user_id', $user->id)
                    ->active()
                    ->get()
                    ->each
                    ->revoke();
            }

            $token = $user->createAuthToken('auth_token');

            $refreshToken = RefreshToken::create([
                'user_id' => $user->id,
                'token' => RefreshToken::generateToken(),
                'device_name' => $request->device_name ?? 'unknown',
                'device_type' => $request->device_type ?? 'mobile',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'expires_at' => now()->addDays(30),
                'is_active' => true,
            ]);

            $user->load('profile', 'roles.permissions');

            return response()->json([
                'success' => true,
                'message' => 'Connexion réussie',
                'data' => [
                    'user' => new UserResource($user),
                    'token' => $token,
                    'refresh_token' => $refreshToken->token,
                    'expires_at' => now()
                        ->addMinutes((int) config('sanctum.expiration', 1440))
                        ->toISOString(),
                ],
            ], 200);
        } catch (Throwable $exception) {
            // Keep internal exception details in server logs only.
            // The request ID lets us correlate the mobile response with Render logs.
            $requestId = (string) Str::uuid();

            Log::error('Échec technique lors de la connexion.', [
                'request_id' => $requestId,
                'exception' => $exception,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la connexion. Veuillez réessayer.',
                'code' => 'AUTH_LOGIN_FAILED',
                'request_id' => $requestId,
            ], 500);
        }
    }

    /**
     * Déconnexion (révoquer le token courant)
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout(Request $request)
    {
        try {
            $request->validate([
                'refresh_token' => 'nullable|string|max:500',
            ]);

            $user = $request->user();
            $user->currentAccessToken()?->delete();

            $refreshToken = $request->input('refresh_token');
            if (is_string($refreshToken) && $refreshToken !== '') {
                RefreshToken::query()
                    ->where('user_id', $user->id)
                    ->where('token', $refreshToken)
                    ->active()
                    ->get()
                    ->each
                    ->revoke();
            } else {
                // Older clients do not submit the refresh token on logout.
                $user->revokeAllTokens();
            }

            return response()->json([
                'success' => true,
                'message' => 'Déconnexion réussie',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la déconnexion',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

    /**
     * Déconnexion de tous les appareils
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logoutAll(Request $request)
    {
        try {
            // Révoquer tous les tokens
            $request->user()->revokeAllTokens();

            return response()->json([
                'success' => true,
                'message' => 'Déconnexion de tous les appareils réussie',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la déconnexion',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

    /**
     * Afficher le profil de l'utilisateur connecté
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function profile(Request $request)
    {
        try {
            $user = $request->user()->load('profile', 'roles');

            return response()->json([
                'success' => true,
                'message' => 'Profil récupéré avec succès',
                'data' => new UserResource($user),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du profil',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

    /**
     * Mettre à jour le profil de l'utilisateur
     * 
     * @param UpdateProfileRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateProfile(UpdateProfileRequest $request)
{
    try {
        $user = $request->user();

        $validated = $request->validated();

        // Only update the account name when the client actually submitted it.
        // Profile fields (including explicit null and false values) are handled
        // separately by the dedicated FormRequest allow-list.
        if (array_key_exists('name', $validated)) {
            $user->update(['name' => $validated['name']]);
        }

        $profileData = $request->validatedProfileData();

        if ($profileData !== []) {
            if ($user->profile) {
                $user->profile->update($profileData);
            } else {
                $user->profile()->create($profileData);
            }
        }

        $user->load('profile', 'roles');

        return response()->json([
            'success' => true,
            'message' => 'Profil mis à jour avec succès',
            'data' => new UserResource($user),
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Erreur lors de la mise à jour du profil',
            'error' => 'Une erreur interne est survenue.',
        ], 500);
    }
}

    /**
     * Changer le mot de passe
     * 
     * @param ChangePasswordRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function changePassword(ChangePasswordRequest $request)
    {
        try {
            $user = $request->user();

            // Vérifier le mot de passe actuel
            if (!$request->isCurrentPasswordValid()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mot de passe actuel incorrect',
                    'errors' => [
                        'current_password' => ['Le mot de passe actuel est incorrect'],
                    ],
                ], 422);
            }

            // Mettre à jour le mot de passe
            $user->update([
                'password' => Hash::make($request->new_password),
            ]);

            $user->revokeAllTokens();

            return response()->json([
                'success' => true,
                'message' => 'Mot de passe changé. Veuillez vous reconnecter.',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du changement de mot de passe',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

    /**
     * Envoyer le lien de réinitialisation du mot de passe
     * 
     * @param ForgotPasswordRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function forgotPassword(ForgotPasswordRequest $request)
    {
        try {
            Password::sendResetLink($request->only('email'));

            return response()->json([
                'success' => true,
                'message' => 'Si un compte est associé à cette adresse, un lien de réinitialisation sera envoyé.',
            ], 200);

        } catch (\Exception $e) {
            report($e);

            // Keep the response uniform to prevent account enumeration.
            return response()->json([
                'success' => true,
                'message' => 'Si un compte est associé à cette adresse, un lien de réinitialisation sera envoyé.',
            ], 200);
        }
    }

    /**
     * Réinitialiser le mot de passe
     * 
     * @param ResetPasswordRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resetPassword(ResetPasswordRequest $request)
    {
        try {
            $status = Password::reset(
                $request->only('email', 'password', 'password_confirmation', 'token'),
                function (User $user, string $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                    ])->setRememberToken(Str::random(60));

                    $user->save();

                    // Révoquer tous les tokens
                    $user->revokeAllTokens();
                }
            );

            if ($status === Password::PASSWORD_RESET) {
                return response()->json([
                    'success' => true,
                    'message' => 'Mot de passe réinitialisé avec succès',
                ], 200);
            }

            return response()->json([
                'success' => false,
                'message' => 'Le lien de réinitialisation est invalide ou expiré.',
                'errors' => [
                    'token' => ['Le lien de réinitialisation est invalide ou expiré.'],
                ],
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la réinitialisation',
            ], 500);
        }
    }

    /**
     * Upload de la photo de profil
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadAvatar(UploadAvatarRequest $request, MediaStorageService $media)
{
    try {
        $user = $request->user();
        $oldAvatar = $user->profile?->avatar;
        $path = $media->store($request->file('avatar'), 'avatars/'.$user->id);

        try {
            if ($user->profile) {
                $user->profile->update(['avatar' => $path]);
            } else {
                $user->profile()->create(['avatar' => $path]);
            }
        } catch (\Throwable $exception) {
            $media->delete($path);
            throw $exception;
        }

        if ($oldAvatar && $oldAvatar !== $path) {
            $media->delete($oldAvatar);
        }

        // Recharger avec les relations
        $user->load('profile', 'roles');

        return response()->json([
            'success' => true,
            'message' => 'Photo de profil mise à jour',
            'data' => [
                'user' => new UserResource($user),
                'avatar_url' => $media->url($path),
            ],
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Erreur lors de l\'upload de la photo',
            'error' => 'Une erreur interne est survenue.',
        ], 500);
    }
}

    /**
     * Vérifier la validité du token
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkToken(Request $request)
    {
        try {
            $user = $request->user()->load('profile', 'roles');

            return response()->json([
                'success' => true,
                'message' => 'Token valide',
                'data' => new UserResource($user),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Token invalide',
                'error' => 'Une erreur interne est survenue.',
            ], 401);
        }
    }

    /**
     * Vérifier l'email de l'utilisateur
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyEmail(Request $request, int $id, string $hash)
    {
        // Email verification must come from Laravel's temporary signed URL.
        // An arbitrary user-supplied ID is never sufficient to verify an account.
        if (!$request->hasValidSignature()) {
            return response()->json([
                'success' => false,
                'message' => 'Lien de vérification invalide ou expiré.',
            ], 403);
        }

        $user = User::findOrFail($id);
        $expectedHash = sha1($user->getEmailForVerification());

        if (!hash_equals($expectedHash, $hash)) {
            return response()->json([
                'success' => false,
                'message' => 'Lien de vérification invalide.',
            ], 403);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'success' => true,
                'message' => 'Adresse e-mail déjà vérifiée.',
            ]);
        }

        $user->markEmailAsVerified();

        return response()->json([
            'success' => true,
            'message' => 'Adresse e-mail vérifiée avec succès.',
        ]);
    }

    /**
     * Renvoyer le lien de vérification
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resendVerification(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentification requise.',
            ], 401);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'success' => true,
                'message' => 'Adresse e-mail déjà vérifiée.',
            ]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json([
            'success' => true,
            'message' => 'Lien de vérification envoyé à votre adresse e-mail.',
        ]);
    }

    /**
     * Liste des utilisateurs (admin uniquement)
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function listUsers(Request $request)
    {
        try {
            $users = User::with('profile', 'roles')
                        ->paginate($request->per_page ?? 15);

            return response()->json([
                'success' => true,
                'message' => 'Liste des utilisateurs récupérée',
                'data' => UserResource::collection($users),
                'pagination' => [
                    'total' => $users->total(),
                    'per_page' => $users->perPage(),
                    'current_page' => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

    /**
     * Afficher un utilisateur (admin uniquement)
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function showUser(int $id)
    {
        try {
            $user = User::with('profile', 'roles')->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur récupéré',
                'data' => new UserResource($user),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Utilisateur introuvable',
                'error' => 'Une erreur interne est survenue.',
            ], 404);
        }
    }

    /**
     * Mettre à jour un utilisateur (admin uniquement)
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateUser(Request $request, int $id)
    {
        try {
            $user = User::findOrFail($id);

            $request->validate([
                'name' => 'sometimes|string|max:255',
                'email' => 'sometimes|email|unique:users,email,' . $id,
                'is_active' => 'sometimes|boolean',
            ]);

            $user->update($request->only(['name', 'email', 'is_active']));

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur mis à jour',
                'data' => new UserResource($user->load('profile', 'roles')),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

    /**
     * Supprimer un utilisateur (admin uniquement)
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteUser(int $id)
    {
        try {
            $user = User::findOrFail($id);
            
            // Révoquer tous les tokens
            $user->revokeAllTokens();
            
            // Supprimer l'utilisateur (soft delete)
            $user->delete();

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur supprimé',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

    /**
     * Changer le rôle d'un utilisateur (admin uniquement)
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function changeUserRole(Request $request, int $id)
    {
        try {
            $user = User::findOrFail($id);

            $request->validate([
                'roles' => 'required|array',
                'roles.*' => 'exists:roles,name',
            ]);

            // Synchroniser les rôles
            $roleIds = Role::whereIn('name', $request->roles)->pluck('id')->toArray();
            $user->roles()->sync($roleIds);

            return response()->json([
                'success' => true,
                'message' => 'Rôles mis à jour',
                'data' => new UserResource($user->load('profile', 'roles')),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du changement de rôle',
                'error' => 'Une erreur interne est survenue.',
            ], 500);
        }
    }

   


/**
 * Rafraîchir le token expiré
 * 
 * @param Request $request
 * @return \Illuminate\Http\JsonResponse
 */
public function refreshToken(Request $request)
{
    try {
        $request->validate([
            'refresh_token' => 'required|string|max:500',
        ]);

        return DB::transaction(function () use ($request) {
            $refreshToken = RefreshToken::query()
                ->where('token', $request->input('refresh_token'))
                ->active()
                ->notExpired()
                ->lockForUpdate()
                ->first();

            if (!$refreshToken) {
                return response()->json([
                    'success' => false,
                    'message' => 'Refresh token invalide ou expiré',
                ], 401);
            }

            $user = $refreshToken->user;
            if (!$user) {
                $refreshToken->revoke();
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 401);
            }

            $user->restoreExpiredSuspension();
            if (!$user->canAccessApplication()) {
                $user->revokeAllTokens();
                return response()->json([
                    'success' => false,
                    'message' => 'Ce compte ne peut pas ouvrir de session.',
                    'code' => 'ACCOUNT_INACTIVE',
                ], 403);
            }

            // Consume the old token before issuing its replacement.
            $refreshToken->markAsUsed();

            $newAccessToken = $user->createAuthToken('auth_token');
            $newRefreshToken = RefreshToken::create([
                'user_id' => $user->id,
                'token' => RefreshToken::generateToken(),
                'device_name' => $request->input(
                    'device_name',
                    $refreshToken->device_name,
                ),
                'device_type' => $request->input(
                    'device_type',
                    $refreshToken->device_type,
                ),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'expires_at' => now()->addDays(30),
                'is_active' => true,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Token rafraîchi avec succès',
                'data' => [
                    'token' => $newAccessToken,
                    'refresh_token' => $newRefreshToken->token,
                    'expires_at' => now()
                        ->addMinutes((int) config('sanctum.expiration', 1440))
                        ->toISOString(),
                ],
            ], 200);
        });

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Erreur lors du rafraîchissement du token',
            'error' => 'Une erreur interne est survenue.',
        ], 500);
    }
}

/**
 * Révoquer un refresh token
 * 
 * @param Request $request
 * @return \Illuminate\Http\JsonResponse
 */
public function revokeRefreshToken(Request $request)
{
    try {
        $request->validate([
            'refresh_token' => 'required|string',
        ]);

        $refreshToken = RefreshToken::where('token', $request->refresh_token)->first();

        if (!$refreshToken) {
            return response()->json([
                'success' => false,
                'message' => 'Refresh token introuvable',
            ], 404);
        }

        $refreshToken->revoke();

        return response()->json([
            'success' => true,
            'message' => 'Refresh token révoqué',
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Erreur lors de la révocation',
            'error' => 'Une erreur interne est survenue.',
        ], 500);
    }
}

/**
 * Révoquer tous les refresh tokens d'un utilisateur
 * 
 * @param Request $request
 * @return \Illuminate\Http\JsonResponse
 */
public function revokeAllRefreshTokens(Request $request)
{
    try {
        $refreshTokens = RefreshToken::where('user_id', $request->user()->id)
                                      ->active()
                                      ->get();

        foreach ($refreshTokens as $token) {
            $token->revoke();
        }

        return response()->json([
            'success' => true,
            'message' => 'Tous les refresh tokens ont été révoqués',
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Erreur lors de la révocation',
            'error' => 'Une erreur interne est survenue.',
        ], 500);
    }
}
}