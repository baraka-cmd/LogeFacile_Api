<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\User\UserProfile;
use App\Models\User\Role;
use App\Services\Admin\AdminAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        try {
            $filters = $request->validate([
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
                'page' => ['nullable', 'integer', 'min:1'],
                'search' => ['nullable', 'string', 'max:120'],
                'role' => ['nullable', 'string', 'in:admin,admin_staff,seller,owner,client,tenant,delivery_driver'],
                'status' => ['nullable', 'string', 'in:active,inactive,deactivated,suspended,banned'],
                'sort_by' => ['nullable', 'string', 'in:created_at,name,email,last_login_at'],
                'sort_direction' => ['nullable', 'string', 'in:asc,desc'],
            ]);

            $query = User::with(['roles', 'profile'])
                ->withCount([
                    'orders as total_orders',
                    'favorites as favorites_count',
                    'reviews as reviews_count',
                ])
                ->withSum([
                    'orders as total_spent' => fn ($orders) => $orders->where('payment_status', 'paid'),
                ], 'total');

            // Filtre recherche (nom ou email)
            if (!empty($filters['search'])) {
                $search = trim($filters['search']);
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('email', 'LIKE', "%{$search}%")
                      ->orWhereHas('profile', fn ($profile) => $profile->where('phone', 'LIKE', "%{$search}%"));
                });
            }

            // Filtre rôle
            if (!empty($filters['role'])) {
                $role = $filters['role'];
                $query->whereHas('roles', function ($q) use ($role) {
                    $q->where('name', $role);
                });
            }

            // Filtre statut
            if (!empty($filters['status'])) {
                $status = $filters['status'];
                if ($status === 'active') {
                    $query->where('is_active', true);
                    $query->where('account_status', 'active');
                } elseif ($status === 'inactive' || $status === 'deactivated') {
                    $query->where('account_status', 'deactivated');
                } else {
                    $query->where('account_status', $status);
                }
            }

            $sortBy = $filters['sort_by'] ?? 'created_at';
            $sortDirection = $filters['sort_direction'] ?? 'desc';
            $query->orderBy($sortBy, $sortDirection);

            $users = $query->paginate(
                $filters['per_page'] ?? 20,
                ['*'],
                'page',
                $filters['page'] ?? 1
            );

            $data = $users->map(function ($user) {
                return $this->formatUser($user);
            });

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
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des utilisateurs',
            ], 500);
        }
    }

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
        try {
            $user = User::with(['roles', 'profile', 'addresses'])
                ->withCount([
                    'orders as total_orders',
                    'favorites as favorites_count',
                    'reviews as reviews_count',
                ])
                ->withSum([
                    'orders as total_spent' => fn ($orders) => $orders->where('payment_status', 'paid'),
                ], 'total')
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
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération de l\'utilisateur',
            ], 500);
        }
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
        try {
            $limit = $request->validate([
                'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            ])['limit'] ?? 10;

            $users = User::with(['roles', 'profile'])
                ->withCount([
                    'orders as total_orders',
                    'favorites as favorites_count',
                    'reviews as reviews_count',
                ])
                ->withSum([
                    'orders as total_spent' => fn ($orders) => $orders->where('payment_status', 'paid'),
                ], 'total')
                ->orderByDesc('created_at')
                ->limit($limit)
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Utilisateurs récents récupérés',
                'data' => $users->map(function ($user) {
                    return $this->formatUser($user);
                }),
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des utilisateurs récents',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    // ============================================
    // CRÉATION
    // ============================================

    /**
     * Créer un nouvel utilisateur (avec photo et profil complet).
     *
     * Endpoint : POST /api/v1/admin/users
     *
     * Body (multipart/form-data) :
     * {
     *   "name": "Jean Kamga",
     *   "email": "jean@example.com",
     *   "password": "password123",
     *   "password_confirmation": "password123",
     *   "role": "client",
     *   "phone": "+237 6 51 11 11 11",
     *   "country": "Cameroun",
     *   "city": "Douala",
     *   "address": "Akwa",
     *   "is_active": true,
     *   "avatar": <file>
     * }
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|email|unique:users,email',
                'password' => 'required|string|min:6|confirmed',
                'role' => 'nullable|string|in:admin,admin_staff,seller,owner,client,tenant,delivery_driver',
                'phone' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'city' => 'nullable|string|max:100',
                'address' => 'nullable|string|max:255',
                'is_active' => 'nullable|boolean',
                'avatar' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            ]);

            $roleName = $validated['role'] ?? 'client';
            if (in_array($roleName, ['admin', 'admin_staff'], true)) {
                $this->assertCanManageRoles($request->user());
            }

            DB::beginTransaction();

            // 1. Créer l'utilisateur
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'is_active' => $validated['is_active'] ?? true,
                'account_status' => ($validated['is_active'] ?? true) ? 'active' : 'deactivated',
            ]);

            // 2. Upload de l'avatar
            // 2. Upload de l'avatar (le stockage se fait APRÈS le profil)
            $avatarPath = null;
            if ($request->hasFile('avatar')) {
                $avatarPath = $request->file('avatar')->store('avatars', 'public');
                // ❌ NE PAS faire $user->avatar = ...
                // L'avatar est stocké UNIQUEMENT dans user_profiles
            }

            // 3. Créer le profil
            // 3. Créer le profil
            $nameParts = explode(' ', $validated['name'], 2);
            UserProfile::create([
                'user_id' => $user->id,
                'first_name' => $nameParts[0] ?? null,
                'last_name' => $nameParts[1] ?? null,
                'phone' => $validated['phone'] ?? null,
                'country' => $validated['country'] ?? null,
                'city' => $validated['city'] ?? null,
                'address' => $validated['address'] ?? null,
                'avatar' => $avatarPath,   // ✅ Stocké ICI
                'language' => 'fr',
                'currency' => 'FCFA',
            ]);

            // 4. Assigner le rôle
            $role = Role::where('name', $roleName)->first();

            if (!$role) {
                $role = Role::where('name', 'client')->first();
            }

            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }

            $this->logUserAction($request->user(), 'create_user', $user, null, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $roleName,
                'account_status' => $user->account_status,
            ]);

            DB::commit();

            // 5. Recharger
            $user->load(['roles', 'profile']);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur créé avec succès',
                'data' => $this->formatUserDetailed($user),
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création de l\'utilisateur',
            ], 500);
        }
    }

    // ============================================
    // MODIFICATION
    // ============================================

    /**
     * Mettre à jour un utilisateur (avec photo et profil).
     *
     * Endpoint : PUT /api/v1/admin/users/{id}
     *
     * Body (multipart/form-data) :
     * {
     *   "_method": "PUT",
     *   "name": "Jean Kamga",
     *   "email": "jean@example.com",
     *   "phone": "...",
     *   "country": "...",
     *   "city": "...",
     *   "address": "...",
     *   "is_active": true,
     *   "role": "client",
     *   "avatar": <file>
     * }
     */
    public function update(Request $request, $id)
    {
        try {
            $user = User::with(['roles', 'profile'])->find($id);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 404);
            }

            $this->assertCanManageAdminTarget($request->user(), $user);

            $validated = $request->validate([
                'name' => 'sometimes|string|max:255',
                'email' => 'sometimes|email|unique:users,email,' . $id,
                'password' => 'nullable|string|min:6|confirmed',
                'phone' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'city' => 'nullable|string|max:100',
                'address' => 'nullable|string|max:255',
                'is_active' => 'sometimes|boolean',
                'role' => 'nullable|string|in:admin,admin_staff,seller,owner,client,tenant,delivery_driver',
                'avatar' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            ]);

            if (in_array($validated['role'] ?? null, ['admin', 'admin_staff'], true)) {
                $this->assertCanManageRoles($request->user());
            }

            if (
                array_key_exists('is_active', $validated)
                && (bool) $validated['is_active'] !== (bool) $user->is_active
            ) {
                abort(409, 'Utilisez l’action dédiée pour activer ou désactiver un compte.');
            }

            if (
                isset($validated['is_active'])
                && $user->account_status !== 'active'
                && $validated['is_active']
            ) {
                abort(409, 'Utilisez l’action dédiée pour réactiver ou lever la suspension de ce compte.');
            }
            if ($user->isAdmin() && (
                (isset($validated['is_active']) && !$validated['is_active'])
                || (isset($validated['role']) && $validated['role'] !== 'admin')
            )) {
                $this->assertAdminRemainsOperational($user);
                abort(409, 'Les opérations sensibles sur un administrateur doivent utiliser une action dédiée.');
            }

            $oldData = [
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'roles' => $user->roles->pluck('name')->all(),
            ];

            DB::beginTransaction();

            // 1. Mettre à jour l'utilisateur
            if (isset($validated['name'])) {
                $user->name = $validated['name'];
            }
            if (isset($validated['email'])) {
                $user->email = $validated['email'];
            }
            if (isset($validated['is_active'])) {
                $user->is_active = $validated['is_active'];
                $user->account_status = $validated['is_active'] ? 'active' : 'deactivated';
            }
            if (!empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }

            // 2. Upload du nouvel avatar
            // 2. Upload du nouvel avatar (stocké dans user_profiles)
            $avatarPath = null;
            if ($request->hasFile('avatar')) {
                if ($user->profile?->avatar && Storage::disk('public')->exists($user->profile->avatar)) {
                    Storage::disk('public')->delete($user->profile->avatar);
                }
                $avatarPath = $request->file('avatar')->store('avatars', 'public');
            }
            $user->save();
            if ($user->wasChanged('is_active') && !$user->is_active) {
                $user->tokens()->delete();
                \App\Models\RefreshToken::where('user_id', $user->id)
                    ->active()
                    ->get()
                    ->each
                    ->revoke();
            }

            // 3. Mettre à jour le profil
            $profile = $user->profile;
            if (!$profile) {
                $profile = new UserProfile();
                $profile->user_id = $user->id;
            }

            if (isset($validated['name'])) {
                $nameParts = explode(' ', $validated['name'], 2);
                $profile->first_name = $nameParts[0] ?? null;
                $profile->last_name = $nameParts[1] ?? null;
            }
            if (isset($validated['phone'])) $profile->phone = $validated['phone'];
            if (isset($validated['country'])) $profile->country = $validated['country'];
            if (isset($validated['city'])) $profile->city = $validated['city'];
            if (isset($validated['address'])) $profile->address = $validated['address'];
            if ($avatarPath != null) $profile->avatar = $avatarPath;

            $profile->save();

            // 4. Changer le rôle
            if (!empty($validated['role'])) {
                $role = Role::where('name', $validated['role'])->first();
                if ($role) {
                    $user->roles()->syncWithoutDetaching([$role->id]);
                }
            }

            $this->logUserAction($request->user(), 'update_user', $user, $oldData, [
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'account_status' => $user->account_status,
                'roles' => $user->roles()->pluck('name')->all(),
            ]);

            DB::commit();

            // 5. Recharger
            $user->load(['roles', 'profile']);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur mis à jour avec succès',
                'data' => $this->formatUserDetailed($user),
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour de l\'utilisateur',
            ], 500);
        }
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
        try {
            $actor = request()->user();

            DB::transaction(function () use ($id, $actor): void {
                $this->lockAdminRoleForGovernance();
                $user = User::query()->lockForUpdate()->findOrFail($id);

                abort_if($actor->is($user), 422, 'Vous ne pouvez pas supprimer votre propre compte.');
                $this->assertCanManageAdminTarget($actor, $user);
                $this->assertAdminRemainsOperational($user);

                $oldStatus = $user->account_status;
                $this->revokeUserTokens($user);
                $user->update([
                    'is_active' => false,
                    'account_status' => 'deactivated',
                ]);
                $this->logUserAction($actor, 'delete_user', $user, [
                    'account_status' => $oldStatus,
                ], ['account_status' => 'deactivated']);
                $user->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur supprimé avec succès',
            ], 200);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression de l\'utilisateur',
            ], 500);
        }
    }



    public function restore($id)
    {
        try {
            $user = User::withTrashed()->find($id);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 404);
            }

            $this->assertCanManageAdminTarget(request()->user(), $user);
            $user->restore();
            $user->update([
                'is_active' => false,
                'account_status' => 'deactivated',
            ]);
            $this->logUserAction(request()->user(), 'restore_user', $user, null, [
                'account_status' => 'deactivated',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur restauré',
                'data' => $this->formatUser($user),
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la restauration',
            ], 500);
        }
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
        try {
            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 404);
            }

            $this->assertCanManageAdminTarget($request->user(), $user);
            $validated = $request->validate([
                'role' => 'required|string|in:admin,admin_staff,seller,owner,client,tenant,delivery_driver',
            ]);

            if (in_array($validated['role'], ['admin', 'admin_staff'], true)) {
                $this->assertCanManageRoles($request->user());
            }

            if ($user->isAdmin() && $validated['role'] !== 'admin') {
                abort(409, 'Les rôles sont cumulatifs. Le rôle administrateur doit être retiré par une action dédiée.');
            }

            $role = Role::where('name', $validated['role'])->first();

            if (!$role) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rôle introuvable',
                ], 404);
            }

            $oldRoles = $user->roles()->pluck('name')->all();
            $user->roles()->syncWithoutDetaching([$role->id]);
            $user->load(['roles', 'profile']);
            $this->logUserAction($request->user(), 'change_user_role', $user, [
                'roles' => $oldRoles,
            ], [
                'roles' => $user->roles->pluck('name')->all(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Rôle changé avec succès',
                'data' => $this->formatUserDetailed($user),
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du changement de rôle',
            ], 500);
        }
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
        try {
            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 404);
            }

            $this->assertCanManageAdminTarget(request()->user(), $user);
            $this->assertNotPrimaryAdminTarget($user);
            if ($user->account_status === 'banned') {
                return response()->json([
                    'success' => false,
                    'message' => 'Un compte banni doit être réexaminé avant toute réactivation.',
                    'code' => 'ACCOUNT_BANNED',
                ], 409);
            }

            if ($user->account_status === 'suspended') {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisez l’action de levée de suspension pour ce compte.',
                    'code' => 'ACCOUNT_SUSPENDED',
                ], 409);
            }

            $oldStatus = $user->account_status;
            $user->is_active = true;
            $user->account_status = 'active';
            $user->save();
            $this->logUserAction(request()->user(), 'activate_user', $user, [
                'account_status' => $oldStatus,
            ], ['account_status' => 'active']);

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur activé',
                'data' => $this->formatUser($user),
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'activation',
            ], 500);
        }
    }

    /**
     * Désactiver un utilisateur.
     *
     * Endpoint : POST /api/v1/admin/users/{id}/deactivate
     */
    public function deactivate(Request $request, $id)
    {
        try {
            $data = $request->validate([
                'reason' => ['nullable', 'string', 'min:5', 'max:1000'],
            ]);
            $actor = $request->user();

            $user = DB::transaction(function () use ($id, $actor, $data): User {
                $this->lockAdminRoleForGovernance();
                $user = User::query()->lockForUpdate()->findOrFail($id);
                $this->assertCanManageAdminTarget($actor, $user);
                $this->assertAdminRemainsOperational($user);
                abort_if($actor->is($user), 422, 'Vous ne pouvez pas désactiver votre propre compte.');
                abort_if(
                    !$user->is_active && $user->account_status === 'deactivated',
                    409,
                    'Ce compte est déjà désactivé.',
                );

                $oldStatus = $user->account_status;
                $reason = trim((string) ($data['reason'] ?? ''));
                $user->update([
                    'is_active' => false,
                    'account_status' => 'deactivated',
                ]);
                $this->revokeUserTokens($user);
                $this->logUserAction($actor, 'deactivate_user', $user, [
                    'account_status' => $oldStatus,
                ], [
                    'account_status' => 'deactivated',
                    'reason' => $reason !== '' ? $reason : 'Désactivation administrative.',
                ]);

                return $user->fresh(['roles', 'profile']);
            });

            return response()->json([
                'success' => true,
                'message' => 'Utilisateur désactivé',
                'data' => $this->formatUser($user),
            ], 200);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la désactivation',
            ], 500);
        }
    }



    public function suspend(Request $request, $id)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);
        $actor = $request->user();

        $user = DB::transaction(function () use ($id, $actor, $data): User {
            $this->lockAdminRoleForGovernance();
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            $this->assertAdminRemainsOperational($user);
            abort_if($actor->is($user), 422, 'Vous ne pouvez pas suspendre votre propre compte.');
            abort_if($user->account_status === 'banned', 409, 'Un compte banni ne peut pas être suspendu.');
            abort_if($user->account_status === 'suspended', 409, 'Ce compte est déjà suspendu.');

            $oldStatus = $user->account_status;
            $reason = trim($data['reason']);
            $user->update([
                'is_active' => false,
                'account_status' => 'suspended',
                'suspended_at' => now(),
                'suspension_ends_at' => now()->addDays($data['duration_days']),
                'suspension_reason' => $reason,
            ]);
            $this->revokeUserTokens($user);
            $this->logUserAction($actor, 'suspend_user', $user, [
                'account_status' => $oldStatus,
            ], [
                'account_status' => 'suspended',
                'reason' => $reason,
                'suspension_ends_at' => $user->suspension_ends_at?->toIso8601String(),
            ]);

            return $user->fresh(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur suspendu temporairement.',
            'data' => $this->formatUser($user),
        ]);
    }



    public function unsuspend(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $this->assertCanManageAdminTarget($request->user(), $user);
        if ($user->account_status !== 'suspended') {
            abort(409, 'Ce compte n’est pas suspendu.');
        }

        $user->update([
            'is_active' => true,
            'account_status' => 'active',
            'suspended_at' => null,
            'suspension_ends_at' => null,
            'suspension_reason' => null,
        ]);
        $this->logUserAction($request->user(), 'unsuspend_user', $user, [
            'account_status' => 'suspended',
        ], ['account_status' => 'active']);

        return response()->json([
            'success' => true,
            'message' => 'Suspension levée.',
            'data' => $this->formatUser($user->load('roles', 'profile')),
        ]);
    }

    public function ban(Request $request, $id)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $actor = $request->user();

        $user = DB::transaction(function () use ($id, $actor, $data): User {
            $this->lockAdminRoleForGovernance();
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $this->assertCanManageAdminTarget($actor, $user);
            $this->assertAdminRemainsOperational($user);
            abort_if($actor->is($user), 422, 'Vous ne pouvez pas bannir votre propre compte.');
            abort_if($user->account_status === 'banned', 409, 'Ce compte est déjà banni.');

            $oldStatus = $user->account_status;
            $reason = trim($data['reason']);
            $user->update([
                'is_active' => false,
                'account_status' => 'banned',
                'banned_at' => now(),
                'ban_reason' => $reason,
                'banned_by' => $actor->id,
                'suspended_at' => null,
                'suspension_ends_at' => null,
                'suspension_reason' => null,
            ]);
            $this->revokeUserTokens($user);
            $this->logUserAction($actor, 'ban_user', $user, [
                'account_status' => $oldStatus,
            ], [
                'account_status' => 'banned',
                'reason' => $reason,
            ]);

            return $user->fresh(['roles', 'profile']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur banni.',
            'data' => $this->formatUser($user),
        ]);
    }



    public function unban(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $this->assertCanManageAdminTarget($request->user(), $user);
        if ($user->account_status !== 'banned') {
            abort(409, 'Ce compte n’est pas banni.');
        }

        $user->update([
            'is_active' => true,
            'account_status' => 'active',
            'banned_at' => null,
            'ban_reason' => null,
            'banned_by' => null,
        ]);
        $this->logUserAction($request->user(), 'unban_user', $user, [
            'account_status' => 'banned',
        ], ['account_status' => 'active']);

        return response()->json([
            'success' => true,
            'message' => 'Bannissement levé.',
            'data' => $this->formatUser($user->load('roles', 'profile')),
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
        try {
            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 404);
            }

            $validated = $request->validate([
                'avatar' => 'required|image|mimes:jpeg,jpg,png,webp|max:5120',
            ]);

            // Supprimer l'ancien avatar
            if ($user->profile?->avatar && Storage::disk('public')->exists($user->profile->avatar)) {
                Storage::disk('public')->delete($user->profile->avatar);
            }

            // Sauvegarder le nouveau
            $avatarPath = $request->file('avatar')->store('avatars', 'public');

            // Mettre à jour le profil (c'est LUI qui contient l'avatar)
            if ($user->profile) {
                $user->profile->avatar = $avatarPath;
                $user->profile->save();
            } else {
                UserProfile::create([
                    'user_id' => $user->id,
                    'avatar' => $avatarPath,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Avatar mis à jour',
                'data' => [
                    'avatar' => asset('storage/' . $avatarPath),
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'upload de l\'avatar',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Supprimer l'avatar d'un utilisateur.
     *
     * Endpoint : DELETE /api/v1/admin/users/{id}/avatar
     */
    public function deleteAvatar($id)
    {
        try {
            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Utilisateur introuvable',
                ], 404);
            }

            // Supprimer l'avatar du profil
            if ($user->profile?->avatar) {
                if (Storage::disk('public')->exists($user->profile->avatar)) {
                    Storage::disk('public')->delete($user->profile->avatar);
                }
                $user->profile->avatar = null;
                $user->profile->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'Avatar supprimé',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression de l\'avatar',
                'error' => $e->getMessage(),
            ], 500);
        }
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
        try {
            $total = User::count();
            $active = User::where('is_active', true)->where('account_status', 'active')->count();
            $inactive = User::where('account_status', 'deactivated')->count();
            $suspended = User::where('account_status', 'suspended')->count();
            $banned = User::where('account_status', 'banned')->count();
            $admins = User::whereHas('roles', function ($q) {
                $q->where('name', 'admin');
            })->count();
            $sellers = User::whereHas('roles', function ($q) {
                $q->where('name', 'seller');
            })->count();
            $clients = User::whereHas('roles', function ($q) {
                $q->where('name', 'client');
            })->count();
            $staff = User::whereHas('roles', function ($q) {
                $q->where('name', 'admin_staff');
            })->count();

            return response()->json([
                'success' => true,
                'message' => 'Statistiques récupérées',
                'data' => [
                    'total' => (int) $total,
                    'active' => (int) $active,
                    'inactive' => (int) $inactive,
                    'suspended' => (int) $suspended,
                    'banned' => (int) $banned,
                    'admins' => (int) $admins,
                    'staff' => (int) $staff,
                    'sellers' => (int) $sellers,
                    'clients' => (int) $clients,
                    'new_this_month' => User::where('created_at', '>=', now()->startOfMonth())->count(),
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des statistiques',
            ], 500);
        }
    }

    /**
     * Récupérer les utilisateurs par rôle.
     *
     * Endpoint : GET /api/v1/admin/users/stats/by-role
     */
    public function statsByRole()
    {
        try {
            $stats = [
                'admin' => User::whereHas('roles', function ($q) {
                    $q->where('name', 'admin');
                })->count(),
                'seller' => User::whereHas('roles', function ($q) {
                    $q->where('name', 'seller');
                })->count(),
                'client' => User::whereHas('roles', function ($q) {
                    $q->where('name', 'client');
                })->count(),
                'admin_staff' => User::whereHas('roles', function ($q) {
                    $q->where('name', 'admin_staff');
                })->count(),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Utilisateurs par rôle récupérés',
                'data' => $stats,
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération par rôle',
            ], 500);
        }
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
    // Charger le profil si pas déjà chargé
    if (!$user->relationLoaded('profile')) {
        $user->load('profile');
    }

    $ordersCount = $user->getAttribute('total_orders')
        ?? $user->orders()->count();
    $totalSpent = $user->getAttribute('total_spent') ?? 0;

    return [
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'avatar' => $this->resolveAvatarUrl($user),
        'email_verified_at' => $user->email_verified_at
            ? $user->email_verified_at->toIso8601String()
            : null,
        'roles' => $user->roles->map(function ($role) {
            return [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name ?? $role->name,
            ];
        })->toArray(),
        'is_active' => (bool) ($user->is_active ?? true),
        'account_status' => $user->account_status ?? (($user->is_active ?? true) ? 'active' : 'deactivated'),
        'suspension_ends_at' => $user->suspension_ends_at?->toIso8601String(),
        'suspension_reason' => $user->suspension_reason,
        'ban_reason' => $user->ban_reason,

        'total_orders' => (int) $ordersCount,
        'total_spent' => (float) $totalSpent,
        'favorites_count' => (int) ($user->getAttribute('favorites_count') ?? $user->favorites()->count()),
        'reviews_count' => (int) ($user->getAttribute('reviews_count') ?? $user->reviews()->count()),

        // ✅ CORRECTION : lire la vraie valeur depuis la DB
        'last_login_at' => $user->last_login_at
            ? $user->last_login_at->toIso8601String()
            : null,
        'last_activity_at' => $user->updated_at
            ? $user->updated_at->toIso8601String()
            : null,

        'created_at' => $user->created_at
            ? $user->created_at->toIso8601String()
            : null,
        'updated_at' => $user->updated_at
            ? $user->updated_at->toIso8601String()
            : null,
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
    // Charger les relations
    $user->load(['profile', 'roles', 'addresses']);

    if (!array_key_exists('total_orders', $user->getAttributes())) {
        $user->loadCount([
            'orders as total_orders',
            'favorites as favorites_count',
            'reviews as reviews_count',
        ]);
    }
    if (!array_key_exists('total_spent', $user->getAttributes())) {
        $user->loadSum([
            'orders as total_spent' => fn ($orders) => $orders->where('payment_status', 'paid'),
        ], 'total');
    }
    $lastOrder = $user->orders()->latest()->first();

    $data = $this->formatUser($user);

    $data['last_order_at'] = $lastOrder?->created_at?->toIso8601String();

    // ✅ Profil détaillé
    if ($user->profile) {
        $data['profile'] = [
            'first_name' => $user->profile->first_name,
            'last_name' => $user->profile->last_name,
            'phone' => $user->profile->phone,
            'birth_date' => $user->profile->birth_date
                ? $user->profile->birth_date->toDateString()
                : null,
            'gender' => $user->profile->gender,
            'country' => $user->profile->country,
            'city' => $user->profile->city,
            'address' => $user->profile->address,
            'language' => $user->profile->language ?? 'fr',
            'currency' => $user->profile->currency ?? 'FCFA',
        ];

        // Champs à la racine (pour le Flutter)
        $data['first_name'] = $user->profile->first_name;
        $data['last_name'] = $user->profile->last_name;
        $data['phone'] = $user->profile->phone;
        $data['country'] = $user->profile->country;
        $data['city'] = $user->profile->city;
        $data['address'] = $user->profile->address;
        $data['language'] = $user->profile->language ?? 'fr';
        $data['currency'] = $user->profile->currency ?? 'FCFA';
    }

    // ✅ Adresses
    if ($user->addresses) {
        $data['addresses_count'] = $user->addresses->count();
    }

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
        if (!$actor->isAdmin()) {
            abort(403, 'La gestion des rôles est réservée aux administrateurs.');
        }
    }

    private function assertCanManageAdminTarget(User $actor, User $target): void
    {
        $rootId = (int) config('app.admin_root_user_id');
        if ($rootId > 0 && $target->id === $rootId && $actor->id !== $rootId) {
            abort(403, 'Le compte administrateur principal est protégé.');
        }

        if (
            ($target->isAdmin() || $target->hasRole('admin_staff'))
            && !$actor->isAdmin()
        ) {
            abort(403, 'Vous ne pouvez pas modifier un compte du personnel administratif.');
        }
    }

    private function lockAdminRoleForGovernance(): void
    {
        Role::query()
            ->where('name', 'admin')
            ->lockForUpdate()
            ->first();
    }

    private function assertAdminRemainsOperational(User $target): void
    {
        $this->assertNotPrimaryAdminTarget($target);

        if (!$target->isAdmin()) {
            return;
        }

        $activeAdmins = User::query()
            ->where('is_active', true)
            ->where('account_status', 'active')
            ->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->count();

        if ($activeAdmins <= 1) {
            abort(409, 'La dernière administration active ne peut pas être supprimée ou désactivée.');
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
        $reason = is_string($newData['reason'] ?? null) ? $newData['reason'] : null;
        app(AdminAuditService::class)->record(
            request: request(),
            actor: $actor,
            action: $action,
            module: 'users',
            target: $target,
            before: $oldData,
            after: $newData,
            reason: $reason,
            description: 'Action administrative sur un compte utilisateur.',
        );
    }
}