<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\User\UserProfile;
use App\Models\User\Role;
use App\Models\Admin\AdminLog;
use App\Services\Admin\AdminUserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AdminUserController extends Controller
{
    // ============================================
    // LISTE
    // ============================================

    /**
     * Récupérer la liste paginée des utilisateurs.
     *
     * Endpoint : GET /api/v1/admin/users
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'string', 'in:admin,admin_staff,seller,owner,client,tenant,delivery_driver'],
            'profile_type' => ['nullable', 'string', 'in:owner,tenant'],
            // Les comptes Soft Deletes ne sont inclus que via le filtre explicite `deleted`.
            'status' => ['nullable', 'string', 'in:active,inactive,deactivated,suspended,banned,deleted'],
            'needs_attention' => ['nullable', 'boolean'],
            'sort_by' => ['nullable', 'string', 'in:id,created_at,name,email,last_login_at'],
            'sort_direction' => ['nullable', 'string', 'in:asc,desc'],
        ]);

        $users = app(AdminUserService::class)->paginate($filters);
        $data = $users->getCollection()->map(fn (User $user) => $this->formatUser($user));

        return response()->json([
            'success' => true,
            'message' => 'Utilisateurs récupérés avec succès',
            'data' => $data,
            'pagination' => [
                'total' => $users->total(),
                'count' => $users->count(),
                'per_page' => $users->perPage(),
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'has_more' => $users->hasMorePages(),
            ],
        ]);
    }

    // ============================================
    // DÉTAILS
    // ============================================

    // ============================================
    // DÉTAILS
    // ============================================

    /**
     * Récupérer les détails d'un utilisateur.
     *
     * Endpoint : GET /api/v1/admin/users/{id}
     */
    public function show($id)
    {
        $user = User::withTrashed()
            ->with(['roles', 'profile', 'addresses'])
            ->withCount([
                'listings as listings_count',
                'listingFavorites as listing_favorites_count',
                'listingReviews as listing_reviews_count',
                'visitsAsTenant as visits_requested_count',
                'visitsAsOwner as visits_received_count',
                'supportTickets as support_tickets_count',
            ])
            ->find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Utilisateur introuvable',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur récupéré avec succès',
            'data' => $this->formatUserDetailed($user),
        ]);
    }

    public function activity(Request $request, $id)
    {
        $actor = $request->user();
        abort_unless(
            $actor && ($actor->isAdmin() || $actor->hasPermission('admin.users.view_activity')),
            403,
            'Vous ne disposez pas de la permission de consulter l’activité de ce compte.'
        );

        $user = User::withTrashed()->with('roles')->findOrFail($id);
        $this->assertCanManageAdminTarget($actor, $user);

        $filters = $request->validate([
            'section' => ['required', 'string', 'in:visits,reviews,favorites,support'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $section = $filters['section'];
        if ($section === 'favorites' && !$user->isTenant()) {
            return response()->json([
                'success' => true,
                'data' => [],
                'pagination' => [
                    'total' => 0,
                    'current_page' => 1,
                    'per_page' => $filters['per_page'] ?? 20,
                    'last_page' => 1,
                    'has_more' => false,
                ],
            ]);
        }

        $paginator = app(AdminUserService::class)->paginateActivity(
            $user,
            $section,
            $filters['per_page'] ?? 20
        );

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'pagination' => [
                'total' => $paginator->total(),
                'count' => $paginator->count(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /**
     * Récupérer un utilisateur par son email.
     *
     * Endpoint : GET /api/v1/admin/users/by-email/{email}
     */
    public function showByEmail($email)
    {
        try {
            $user = User::with(['roles', 'profile'])
                ->where('email', $email)
                ->first();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur récupéré',
                'data' => $this->formatUserDetailed($user),
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération de l\'utilisateur',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer les utilisateurs récents.
     *
     * Endpoint : GET /api/v1/admin/users/recent
     */
    public function recent(Request $request)
    {
        $limit = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ])['limit'] ?? 10;

        $users = User::query()
            ->with(['roles', 'profile'])
            ->latest('created_at')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Utilisateurs récents récupérés',
            'data' => $users->map(fn (User $user) => $this->formatUser($user)),
        ]);
    }

    // ============================================
    // CRÉATION
    // ============================================

    /**
     * Créer un nouvel utilisateur (avec photo et profil complet).
     *
     * Endpoint : POST /api/v1/admin/users
     *
     * Body (multipart/form-data) : name, email, role (owner|tenant), phone,
     * country, city, address et avatar facultatif. Aucun mot de passe ni rôle
     * administratif n’est accepté ; un lien sécurisé de définition est envoyé.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string', 'in:owner,tenant'],
            'phone' => ['nullable', 'string', 'max:30'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ]);

        $role = Role::query()
            ->where('name', $validated['role'])
            ->where('is_active', true)
            ->firstOrFail();

        // L'administrateur ne choisit jamais le mot de passe permanent du nouvel utilisateur.
        $temporaryPassword = Str::random(64);
        $avatarPath = $request->hasFile('avatar')
            ? $request->file('avatar')->store('avatars', 'public')
            : null;

        try {
            $user = DB::transaction(function () use ($validated, $role, $temporaryPassword, $avatarPath, $request) {
                $user = User::create([
                    'name' => trim($validated['name']),
                    'email' => mb_strtolower(trim($validated['email'])),
                    'password' => Hash::make($temporaryPassword),
                    'is_active' => true,
                    'account_status' => 'active',
                ]);

                $nameParts = preg_split('/\\s+/', trim($validated['name']), 2);
                UserProfile::create([
                    'user_id' => $user->id,
                    'first_name' => $nameParts[0] ?? null,
                    'last_name' => $nameParts[1] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'country' => $validated['country'] ?? null,
                    'city' => $validated['city'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'avatar' => $avatarPath,
                    'language' => 'fr',
                    'currency' => 'FCFA',
                ]);

                // Le profil métier est exclusif : propriétaire OU locataire.
                $user->roles()->sync([$role->id]);

                $this->logUserAction($request->user(), 'create_user', $user, null, [
                    'name' => $user->name,
                    'profile_type' => $role->name,
                    'account_status' => $user->account_status,
                ]);

                return $user->load(['roles', 'profile']);
            });
        } catch (\Throwable $exception) {
            if ($avatarPath) {
                Storage::disk('public')->delete($avatarPath);
            }
            throw $exception;
        }

        $resetLinkStatus = 'not_sent';
        try {
            $resetLinkStatus = Password::sendResetLink(['email' => $user->email]);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'success' => true,
            'message' => $resetLinkStatus === Password::RESET_LINK_SENT
                ? 'Compte créé. Un lien sécurisé de définition du mot de passe a été envoyé.'
                : 'Compte créé, mais le lien de définition du mot de passe n’a pas pu être envoyé.',
            'credential_setup' => $resetLinkStatus === Password::RESET_LINK_SENT ? 'reset_link_sent' : 'reset_link_not_sent',
            'data' => $this->formatUserDetailed($user),
        ], 201);
    }

    // ============================================
    // MODIFICATION
    // ============================================

    /**
     * Mettre à jour un utilisateur (avec photo et profil).
     *
     * Endpoint : PUT /api/v1/admin/users/{id}
     *
     * Body (multipart/form-data) : _method=PUT, nom, email, téléphone,
     * pays, ville, adresse, avatar ou remove_avatar. Le statut, les rôles,
     * permissions et mots de passe sont exclus de cette route.
     */
    public function update(Request $request, $id)
    {
        $user = User::with(['roles', 'profile'])->find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Utilisateur introuvable',
            ], 404);
        }

        $this->assertCanManageAdminTarget($request->user(), $user);

        // Liste blanche : les rôles, statuts, mots de passe et identifiants
        // disposent chacun de leurs opérations administratives dédiées.
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'country' => ['sometimes', 'nullable', 'string', 'max:100'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'avatar' => ['sometimes', 'nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'remove_avatar' => ['sometimes', 'boolean'],
        ]);

        if ($validated === [] && !$request->hasFile('avatar')) {
            abort(422, 'Aucune information modifiable n’a été fournie.');
        }

        $oldData = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->profile?->phone,
            'city' => $user->profile?->city,
            'country' => $user->profile?->country,
        ];

        $oldAvatar = $user->profile?->avatar;
        $removeAvatar = (bool) ($validated['remove_avatar'] ?? false);
        abort_if($removeAvatar && $request->hasFile('avatar'), 422, 'Choisissez soit une nouvelle photo, soit la suppression de la photo actuelle.');
        $newAvatar = $request->hasFile('avatar')
            ? $request->file('avatar')->store('avatars', 'public')
            : null;

        try {
            DB::transaction(function () use ($user, $validated, $newAvatar, $removeAvatar, $request, $oldData) {
                if (array_key_exists('name', $validated)) {
                    $user->name = trim($validated['name']);
                }
                if (array_key_exists('email', $validated)) {
                    $newEmail = mb_strtolower(trim($validated['email']));
                    if ($newEmail !== $user->email) {
                        $user->email = $newEmail;
                        $user->email_verified_at = null;
                    }
                }
                $user->save();

                $profile = $user->profile ?: new UserProfile(['user_id' => $user->id]);
                foreach (['phone', 'country', 'city', 'address'] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $profile->{$field} = $validated[$field];
                    }
                }
                if (array_key_exists('name', $validated)) {
                    $nameParts = preg_split('/\\s+/', trim($validated['name']), 2);
                    $profile->first_name = $nameParts[0] ?? null;
                    $profile->last_name = $nameParts[1] ?? null;
                }
                if ($newAvatar !== null) {
                    $profile->avatar = $newAvatar;
                } elseif ($removeAvatar) {
                    $profile->avatar = null;
                }
                $profile->save();

                $this->logUserAction($request->user(), 'update_user', $user, $oldData, [
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $profile->phone,
                    'city' => $profile->city,
                    'country' => $profile->country,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($newAvatar) {
                Storage::disk('public')->delete($newAvatar);
            }
            throw $exception;
        }

        if (($newAvatar || $removeAvatar) && $oldAvatar && $oldAvatar !== $newAvatar) {
            Storage::disk('public')->delete($oldAvatar);
        }

        $user->refresh()->load(['roles', 'profile', 'addresses']);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur mis à jour avec succès',
            'data' => $this->formatUserDetailed($user),
        ]);
    }

    // ============================================
    // SUPPRESSION
    // ============================================

    /**
     * Supprimer un utilisateur (soft delete).
     *
     * Endpoint : DELETE /api/v1/admin/users/{id}
     */
    public function destroy($id)
    {
        $actor = request()->user();
        abort_if($actor->id === (int) $id, 422, 'Vous ne pouvez pas supprimer votre propre compte.');

        DB::transaction(function () use ($id, $actor) {
            // Verrouiller d'abord tous les administrateurs opérationnels dans
            // un ordre stable, avant de verrouiller le compte cible.
            $operationalAdminIds = $this->lockOperationalAdmins();
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            $this->assertAdminRemainsOperational($user, $operationalAdminIds);

            $oldStatus = $user->account_status;
            $this->revokeUserTokens($user);
            $user->forceFill([
                'is_active' => false,
                'account_status' => 'deactivated',
            ])->save();

            $this->logUserAction($actor, 'delete_user', $user, [
                'account_status' => $oldStatus,
            ], [
                'account_status' => 'deactivated',
                'deleted' => true,
            ]);
            $user->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur supprimé avec succès.',
        ]);
    }

    /**
     * Restaurer un utilisateur supprimé.
     *
     * Endpoint : POST /api/v1/admin/users/{id}/restore
     */
    public function restore($id)
    {
        $actor = request()->user();

        $user = DB::transaction(function () use ($id, $actor) {
            $user = User::withTrashed()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);

            abort_unless($user->trashed(), 409, 'Ce compte n’est pas supprimé.');

            $user->restore();
            $user->forceFill([
                'is_active' => false,
                'account_status' => 'deactivated',
            ])->save();

            $this->logUserAction($actor, 'restore_user', $user, [
                'deleted' => true,
            ], [
                'deleted' => false,
                'account_status' => 'deactivated',
            ]);

            return $user->load(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur restauré et maintenu désactivé.',
            'data' => $this->formatUser($user),
        ]);
    }

    // ============================================
    // RÔLES
    // ============================================

    /**
     * Changer le rôle d'un utilisateur.
     *
     * Endpoint : PUT /api/v1/admin/users/{id}/role
     */
    public function changeRole(Request $request, $id)
    {
        $actor = $request->user();
        $user = User::with('roles')->findOrFail($id);
        $this->assertCanManageAdminTarget($actor, $user);
        $this->assertCanManageRoles($actor);

        $validated = $request->validate([
            'role' => ['required', 'string', 'in:owner,tenant'],
        ]);

        abort_if($user->hasRole(['admin', 'admin_staff']), 409, 'Le profil métier d’un compte administratif ne peut pas être modifié par cette opération.');

        $role = Role::query()
            ->where('name', $validated['role'])
            ->where('is_active', true)
            ->firstOrFail();

        $oldRoles = $user->roles->pluck('name')->all();

        DB::transaction(function () use ($user, $role, $actor, $oldRoles) {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($lockedUser->hasRole(['admin', 'admin_staff']), 409, 'Un compte administratif ne peut pas être converti en profil métier.');

            $businessRoleIds = $lockedUser->roles()
                ->whereIn('roles.name', ['owner', 'tenant', 'client', 'seller', 'delivery_driver'])
                ->pluck('roles.id')
                ->all();

            if ($businessRoleIds !== []) {
                $lockedUser->roles()->detach($businessRoleIds);
            }
            $lockedUser->roles()->syncWithoutDetaching([$role->id]);
            $lockedUser->load('roles');

            $this->logUserAction($actor, 'change_user_profile_type', $lockedUser, [
                'roles' => $oldRoles,
            ], [
                'roles' => $lockedUser->roles->pluck('name')->all(),
                'profile_type' => $role->name,
            ]);
        });

        $user->refresh()->load(['roles', 'profile', 'addresses']);

        return response()->json([
            'success' => true,
            'message' => 'Profil métier mis à jour.',
            'data' => $this->formatUserDetailed($user),
        ]);
    }

    // ============================================
    // STATUTS
    // ============================================

    /**
     * Activer un utilisateur.
     *
     * Endpoint : POST /api/v1/admin/users/{id}/activate
     */
    public function activate($id)
    {
        $actor = request()->user();

        $user = DB::transaction(function () use ($id, $actor) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            $this->assertNotPrimaryAdminTarget($user);

            if ($user->account_status === 'banned') {
                abort(409, 'Un compte banni doit être réexaminé avant toute réactivation.');
            }
            if ($user->account_status === 'suspended') {
                abort(409, 'Utilisez l’action de levée de suspension pour ce compte.');
            }
            if ($user->account_status === 'active' && $user->is_active) {
                abort(409, 'Ce compte est déjà actif.');
            }

            $oldStatus = $user->account_status;
            $user->forceFill([
                'is_active' => true,
                'account_status' => 'active',
            ])->save();

            $this->logUserAction($actor, 'activate_user', $user, [
                'account_status' => $oldStatus,
            ], ['account_status' => 'active']);

            return $user->load(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur activé.',
            'data' => $this->formatUser($user),
        ]);
    }

    /**
     * Désactiver un utilisateur.
     *
     * Endpoint : POST /api/v1/admin/users/{id}/deactivate
     */
    public function deactivate($id)
    {
        $actor = request()->user();
        abort_if((int) $id === $actor->id, 422, 'Vous ne pouvez pas désactiver votre propre compte.');

        $user = DB::transaction(function () use ($id, $actor) {
            // Verrouiller d'abord tous les administrateurs opérationnels dans
            // un ordre stable, avant de verrouiller le compte cible.
            $operationalAdminIds = $this->lockOperationalAdmins();
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            $this->assertAdminRemainsOperational($user, $operationalAdminIds);

            if ($user->account_status === 'deactivated' && !$user->is_active) {
                abort(409, 'Ce compte est déjà désactivé.');
            }

            $oldStatus = $user->account_status;
            $user->forceFill([
                'is_active' => false,
                'account_status' => 'deactivated',
            ])->save();

            $this->revokeUserTokens($user);
            $this->logUserAction($actor, 'deactivate_user', $user, [
                'account_status' => $oldStatus,
            ], ['account_status' => 'deactivated']);

            return $user->load(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur désactivé.',
            'data' => $this->formatUser($user),
        ]);
    }

    public function suspend(Request $request, $id)
    {
        $actor = $request->user();
        abort_if((int) $id === $actor->id, 422, 'Vous ne pouvez pas suspendre votre propre compte.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'ends_at' => ['nullable', 'date', 'after:now'],
        ]);

        abort_if(
            isset($data['duration_days'], $data['ends_at']),
            422,
            'Choisissez soit une durée en jours, soit une date de fin.'
        );

        $endsAt = isset($data['ends_at'])
            ? \Illuminate\Support\Carbon::parse($data['ends_at'])
            : (isset($data['duration_days']) ? now()->addDays($data['duration_days']) : null);

        $user = DB::transaction(function () use ($id, $actor, $data, $endsAt) {
            // Verrouiller d'abord tous les administrateurs opérationnels dans
            // un ordre stable, avant de verrouiller le compte cible.
            $operationalAdminIds = $this->lockOperationalAdmins();
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            $this->assertAdminRemainsOperational($user, $operationalAdminIds);

            abort_if($user->account_status === 'banned', 409, 'Un compte banni ne peut pas être suspendu.');
            abort_if($user->account_status === 'suspended', 409, 'Ce compte est déjà suspendu.');

            $oldStatus = $user->account_status;
            $user->forceFill([
                'is_active' => false,
                'account_status' => 'suspended',
                'suspended_at' => now(),
                'suspension_ends_at' => $endsAt,
                'suspension_reason' => trim($data['reason']),
            ])->save();

            $this->revokeUserTokens($user);
            $this->logUserAction($actor, 'suspend_user', $user, [
                'account_status' => $oldStatus,
            ], [
                'account_status' => 'suspended',
                'reason' => trim($data['reason']),
                'suspension_ends_at' => $user->suspension_ends_at?->toIso8601String(),
            ]);

            return $user->load(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur suspendu.',
            'data' => $this->formatUser($user),
        ]);
    }

    public function unsuspend(Request $request, $id)
    {
        $actor = $request->user();

        $user = DB::transaction(function () use ($id, $actor) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            abort_unless($user->account_status === 'suspended', 409, 'Ce compte n’est pas suspendu.');

            $user->forceFill([
                'is_active' => true,
                'account_status' => 'active',
                'suspended_at' => null,
                'suspension_ends_at' => null,
                'suspension_reason' => null,
            ])->save();

            $this->logUserAction($actor, 'unsuspend_user', $user, [
                'account_status' => 'suspended',
            ], ['account_status' => 'active']);

            return $user->load(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Suspension levée.',
            'data' => $this->formatUser($user),
        ]);
    }

    public function ban(Request $request, $id)
    {
        $actor = $request->user();
        abort_if((int) $id === $actor->id, 422, 'Vous ne pouvez pas bannir votre propre compte.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $user = DB::transaction(function () use ($id, $actor, $data) {
            // Verrouiller d'abord tous les administrateurs opérationnels dans
            // un ordre stable, avant de verrouiller le compte cible.
            $operationalAdminIds = $this->lockOperationalAdmins();
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            $this->assertAdminRemainsOperational($user, $operationalAdminIds);
            abort_if($user->account_status === 'banned', 409, 'Ce compte est déjà banni.');

            $oldStatus = $user->account_status;
            $user->forceFill([
                'is_active' => false,
                'account_status' => 'banned',
                'banned_at' => now(),
                'ban_reason' => trim($data['reason']),
                'banned_by' => $actor->id,
                'suspended_at' => null,
                'suspension_ends_at' => null,
                'suspension_reason' => null,
            ])->save();

            $this->revokeUserTokens($user);
            $this->logUserAction($actor, 'ban_user', $user, [
                'account_status' => $oldStatus,
            ], [
                'account_status' => 'banned',
                'reason' => trim($data['reason']),
            ]);

            return $user->load(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur banni.',
            'data' => $this->formatUser($user),
        ]);
    }

    public function unban(Request $request, $id)
    {
        $actor = $request->user();

        $user = DB::transaction(function () use ($id, $actor) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            abort_unless($user->account_status === 'banned', 409, 'Ce compte n’est pas banni.');

            $user->forceFill([
                'is_active' => true,
                'account_status' => 'active',
                'banned_at' => null,
                'ban_reason' => null,
                'banned_by' => null,
            ])->save();

            $this->logUserAction($actor, 'unban_user', $user, [
                'account_status' => 'banned',
            ], ['account_status' => 'active']);

            return $user->load(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Bannissement levé.',
            'data' => $this->formatUser($user),
        ]);
    }

    // ============================================
    // UPLOAD D'AVATAR (ENDPOINT DÉDIÉ)
    // ============================================

    /**
     * Upload l'avatar d'un utilisateur.
     *
     * Endpoint : POST /api/v1/admin/users/{id}/avatar
     */
    public function uploadAvatar(Request $request, $id)
    {
        $actor = $request->user();
        $user = User::with(['profile', 'roles'])->findOrFail($id);
        $this->assertCanManageAdminTarget($actor, $user);

        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ]);

        $oldAvatar = $user->profile?->avatar;
        $newAvatar = $request->file('avatar')->store('avatars', 'public');

        try {
            DB::transaction(function () use ($user, $actor, $oldAvatar, $newAvatar) {
                $profile = $user->profile ?: new UserProfile(['user_id' => $user->id]);
                $profile->avatar = $newAvatar;
                $profile->save();

                $this->logUserAction($actor, 'update_user_avatar', $user, [
                    'avatar' => $oldAvatar ? 'present' : null,
                ], [
                    'avatar' => 'updated',
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($newAvatar);
            throw $exception;
        }

        if ($oldAvatar && $oldAvatar !== $newAvatar) {
            Storage::disk('public')->delete($oldAvatar);
        }

        return response()->json([
            'success' => true,
            'message' => 'Photo de profil mise à jour.',
            'data' => ['avatar' => asset('storage/'.$newAvatar)],
        ]);
    }

    /**
     * Supprimer l'avatar d'un utilisateur.
     *
     * Endpoint : DELETE /api/v1/admin/users/{id}/avatar
     */
    public function deleteAvatar(Request $request, $id)
    {
        $actor = $request->user();

        $oldAvatar = DB::transaction(function () use ($id, $actor) {
            $user = User::with(['profile', 'roles'])->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);

            $oldAvatar = $user->profile?->avatar;
            if (!$oldAvatar) {
                abort(409, 'Ce compte ne possède pas de photo de profil.');
            }

            $user->profile->avatar = null;
            $user->profile->save();

            $this->logUserAction($actor, 'delete_user_avatar', $user, [
                'avatar' => 'present',
            ], [
                'avatar' => null,
            ]);

            return $oldAvatar;
        });

        Storage::disk('public')->delete($oldAvatar);

        return response()->json([
            'success' => true,
            'message' => 'Photo de profil supprimée.',
        ]);
    }

    // ============================================
    // STATISTIQUES
    // ============================================

    /**
     * Récupérer les statistiques des utilisateurs.
     *
     * Endpoint : GET /api/v1/admin/users/stats/count
     */
    public function statsCount()
    {
        $counts = [
            'total' => User::query()->count(),
            'active' => User::query()->where('is_active', true)->where(fn ($query) => $query->where('account_status', 'active')->orWhereNull('account_status'))->count(),
            'inactive' => User::query()->where(function ($query) {
                $query->where('account_status', 'deactivated')
                    ->orWhere(fn ($legacy) => $legacy->whereNull('account_status')->where('is_active', false));
            })->count(),
            'suspended' => User::query()->where('account_status', 'suspended')->count(),
            'banned' => User::query()->where('account_status', 'banned')->count(),
            'admins' => User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->count(),
            'staff' => User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin_staff'))->count(),
            'owners' => User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', ['owner', 'seller']))->count(),
            'tenants' => User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', ['tenant', 'client']))->count(),
            'new_this_month' => User::query()->where('created_at', '>=', now()->startOfMonth())->count(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Statistiques des comptes récupérées.',
            'data' => $counts,
        ]);
    }

    /**
     * Récupérer les utilisateurs par rôle.
     *
     * Endpoint : GET /api/v1/admin/users/stats/by-role
     */
    public function statsByRole()
    {
        return response()->json([
            'success' => true,
            'message' => 'Répartition des profils et rôles récupérée.',
            'data' => [
                'admin' => User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->count(),
                'admin_staff' => User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin_staff'))->count(),
                'owner' => User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', ['owner', 'seller']))->count(),
                'tenant' => User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', ['tenant', 'client']))->count(),
            ],
        ]);
    }

    // ============================================
    // HELPERS PRIVÉS
    // ============================================

    /**
     * Formater un utilisateur (version simple).
     */
    /**
 * Formater un utilisateur (version simple — pour la liste).
 */
    private function formatUser(User $user): array
    {
        if (!$user->relationLoaded('profile')) {
            $user->load('profile');
        }
        if (!$user->relationLoaded('roles')) {
            $user->load('roles');
        }

        $roleNames = $user->roles->pluck('name')->all();
        $profileTypes = [];
        $actor = request()->user();
        $canViewContact = $actor && ($actor->isAdmin() || $actor->hasPermission('admin.users.view_contact'));
        $canViewSensitive = $actor && ($actor->isAdmin() || $actor->hasPermission('admin.users.view_sensitive'));
        if (array_intersect(['owner', 'seller'], $roleNames)) {
            $profileTypes[] = 'owner';
        }
        if (array_intersect(['tenant', 'client'], $roleNames)) {
            $profileTypes[] = 'tenant';
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $canViewContact ? $user->email : null,
            'avatar' => $this->resolveAvatarUrl($user),
            'phone' => $canViewContact ? $user->profile?->phone : null,
            'city' => $user->profile?->city,
            'country' => $user->profile?->country,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'roles' => $user->roles->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name ?? $role->name,
            ])->values()->all(),
            'profile_types' => $profileTypes,
            'profile_type' => count($profileTypes) === 1 ? $profileTypes[0] : null,
            'is_active' => (bool) ($user->is_active ?? true),
            'account_status' => $user->trashed() ? 'deleted' : ($user->account_status ?? (($user->is_active ?? true) ? 'active' : 'deactivated')),
            'deleted_at' => $user->deleted_at?->toIso8601String(),
            'suspended_at' => $user->suspended_at?->toIso8601String(),
            'suspension_ends_at' => $user->suspension_ends_at?->toIso8601String(),
            'suspension_reason' => $canViewSensitive ? $user->suspension_reason : null,
            'banned_at' => $user->banned_at?->toIso8601String(),
            'ban_reason' => $canViewSensitive ? $user->ban_reason : null,
            'listings_count' => (int) ($user->getAttribute('listings_count') ?? 0),
            'listing_favorites_count' => (int) ($user->getAttribute('listing_favorites_count') ?? 0),
            'listing_reviews_count' => (int) ($user->getAttribute('listing_reviews_count') ?? 0),
            'visits_requested_count' => (int) ($user->getAttribute('visits_requested_count') ?? 0),
            'visits_received_count' => (int) ($user->getAttribute('visits_received_count') ?? 0),
            'support_tickets_count' => (int) ($user->getAttribute('support_tickets_count') ?? 0),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            // Aucune date d'activité métier fiable n'est enregistrée actuellement.
            'last_activity_at' => null,
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Formater un utilisateur détaillé (avec profil).
     */
    /**
 * Formater un utilisateur détaillé (avec profil et stats).
 */
    private function formatUserDetailed(User $user): array
    {
        $user->loadMissing(['profile', 'roles', 'addresses']);
        $data = $this->formatUser($user);

        $actor = request()->user();
        $canViewContact = $actor && ($actor->isAdmin() || $actor->hasPermission('admin.users.view_contact'));
        $canViewSensitive = $actor && ($actor->isAdmin() || $actor->hasPermission('admin.users.view_sensitive'));

        if ($user->profile) {
            $data['profile'] = [
                'first_name' => $user->profile->first_name,
                'last_name' => $user->profile->last_name,
                'phone' => $canViewContact ? $user->profile->phone : null,
                'birth_date' => $canViewSensitive ? $user->profile->birth_date?->toDateString() : null,
                'gender' => $canViewSensitive ? $user->profile->gender : null,
                'country' => $user->profile->country,
                'city' => $user->profile->city,
                'address' => $canViewSensitive ? $user->profile->address : null,
                'language' => $user->profile->language ?? 'fr',
                'currency' => $user->profile->currency ?? 'FCFA',
            ];
        }

        if ($canViewSensitive) {
            $data['addresses_count'] = $user->addresses->count();
        }
        $activity = app(AdminUserService::class)->activityFor($user);

        $actor = request()->user();
        if ($actor && ($actor->isAdmin() || $actor->hasPermission('admin.audit.view'))) {
            $activity['admin_history'] = AdminLog::query()
                ->with('user:id,name')
                ->where('target_type', User::class)
                ->where('target_id', (string) $user->id)
                ->latest('created_at')
                ->limit(30)
                ->get()
                ->map(function (AdminLog $log): array {
                    $allowedKeys = [
                        'account_status',
                        'reason',
                        'suspension_ends_at',
                        'roles',
                        'profile_type',
                        'deleted',
                        'avatar',
                    ];

                    return [
                        'id' => $log->id,
                        'action' => $log->action,
                        'description' => $log->description,
                        'actor_name' => $log->user?->name,
                        'created_at' => $log->created_at?->toIso8601String(),
                        'is_successful' => (bool) $log->is_successful,
                        'old_data' => array_intersect_key($log->old_data ?? [], array_flip($allowedKeys)),
                        'new_data' => array_intersect_key($log->new_data ?? [], array_flip($allowedKeys)),
                    ];
                })
                ->values()
                ->all();
        }

        $data['activity'] = $activity;

        return $data;
    }

    /**
     * Résoudre l'URL de l'avatar (depuis user_profiles).
     */
    private function resolveAvatarUrl(User $user): ?string
    {
        $avatar = $user->profile?->avatar;
        if (!$avatar) return null;
        if (str_starts_with($avatar, 'http')) return $avatar;
        return asset('storage/' . $avatar);
    }

    private function assertCanManageRoles(User $actor): void
    {
        if (!$actor->isAdmin() && !$actor->hasPermission('admin.users.manage_roles')) {
            abort(403, 'Vous ne disposez pas de la permission de gestion des profils métier.');
        }
    }

    private function assertCanManageAdminTarget(User $actor, User $target): void
    {
        $rootId = (int) config('app.admin_root_user_id');
        if ($rootId > 0 && $target->id === $rootId && $actor->id !== $rootId) {
            abort(403, 'Le compte administrateur principal est protégé.');
        }

        if ($target->hasRole(['admin', 'admin_staff']) && !$actor->isAdmin()) {
            abort(403, 'Vous ne pouvez pas modifier un compte du personnel administratif.');
        }
    }

    /**
     * Verrouille les administrateurs opérationnels dans un ordre global stable.
     * Cet appel doit précéder le verrouillage du compte cible dans la transaction.
     */
    private function lockOperationalAdmins()
    {
        return User::query()
            ->where('users.is_active', true)
            ->where('users.account_status', 'active')
            ->whereHas('roles', fn ($query) => $query
                ->where('roles.name', 'admin')
                ->where('roles.is_active', true))
            ->orderBy('users.id')
            ->lockForUpdate()
            ->pluck('users.id');
    }

    private function assertAdminRemainsOperational(User $target, $operationalAdminIds): void
    {
        $this->assertNotPrimaryAdminTarget($target);

        if (!$target->isAdmin()) {
            return;
        }

        if ($operationalAdminIds->count() <= 1) {
            abort(409, 'Le dernier administrateur opérationnel ne peut pas être désactivé, suspendu, banni ou supprimé.');
        }
    }

    private function assertNotPrimaryAdminTarget(User $target): void
    {
        $rootId = (int) config('app.admin_root_user_id');
        if ($rootId > 0 && $target->id === $rootId) {
            abort(409, 'Le compte administrateur principal ne peut pas être supprimé, suspendu, banni ou rétrogradé.');
        }
    }

    private function revokeUserTokens(User $user): void
    {
        $user->tokens()->delete();
        \App\Models\RefreshToken::where('user_id', $user->id)
            ->active()
            ->get()
            ->each
            ->revoke();
    }

    private function logUserAction(
        User $actor,
        string $action,
        User $target,
        ?array $oldData,
        ?array $newData
    ): void {
        AdminLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'users',
            'description' => 'Action administrative sur un compte utilisateur.',
            'target_type' => User::class,
            'target_id' => (string) $target->id,
            'old_data' => $oldData,
            'new_data' => $newData,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'is_successful' => true,
        ]);
    }
}