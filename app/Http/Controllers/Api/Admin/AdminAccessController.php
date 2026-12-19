<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\User;
use App\Support\AdminPermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminAccessController extends Controller
{

    public function permissions()
    {
        return response()->json([
            'success' => true,
            'data' => Permission::query()
                ->whereIn('name', AdminPermissionCatalog::assignableNames())
                ->where('is_active', true)
                ->orderBy('group')
                ->orderBy('name')
                ->get(['name', 'display_name', 'group', 'action', 'is_active'])
                ->map(fn (Permission $permission) => $this->permissionPayload($permission))
                ->values(),
        ]);
    }

    public function staffRole()
    {
        $role = Role::query()->where('name', 'admin_staff')->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name,
                'lock_version' => (int) $role->lock_version,
                'permissions' => $role->permissions()
                    ->orderBy('permissions.group')
                    ->orderBy('permissions.name')
                    ->get(['permissions.name', 'permissions.display_name', 'permissions.group', 'permissions.action', 'permissions.is_active'])
                    ->map(fn (Permission $permission) => $this->permissionPayload($permission))
                    ->values(),
                'assigned_users_count' => $role->users()->count(),
            ],
        ]);
    }

    public function updateStaffRolePermissions(Request $request)
    {
        $data = $request->validate([
            'permission_names' => ['present', 'array', 'max:50'],
            'permission_names.*' => ['required', 'string', 'distinct', 'in:' . implode(',', AdminPermissionCatalog::assignableNames())],
            'expected_version' => ['required', 'integer', 'min:1'],
        ]);

        $role = Role::query()->where('name', 'admin_staff')->firstOrFail();

        $result = DB::transaction(function () use ($role, $data, $request): string {
            $lockedRole = Role::query()
                ->whereKey($role->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedRole->lock_version !== (int) $data['expected_version']) {
                return 'stale';
            }

            $permissionIds = Permission::query()
                ->whereIn('name', $data['permission_names'])
                ->where('is_active', true)
                ->pluck('id');

            if ($permissionIds->count() !== count($data['permission_names'])) {
                return 'invalid';
            }

            $oldNames = $lockedRole->permissions()->pluck('permissions.name')->all();
            $preservedPermissionIds = $lockedRole->permissions()
                ->where(function ($query) {
                    $query->whereNotIn('permissions.name', AdminPermissionCatalog::assignableNames())
                        ->orWhere('permissions.is_active', false);
                })
                ->pluck('permissions.id');

            $syncPermissionIds = $permissionIds
                ->merge($preservedPermissionIds)
                ->unique()
                ->values();
            $lockedRole->permissions()->sync($syncPermissionIds);
            $lockedRole->forceFill([
                'lock_version' => (int) $lockedRole->lock_version + 1,
            ])->save();

            $newNames = $lockedRole->permissions()->pluck('permissions.name')->all();

            AdminLog::create([
                'user_id' => $request->user()->id,
                'action' => 'update_staff_permissions',
                'module' => 'users',
                'description' => 'Modification des permissions du rôle personnel administratif.',
                'target_type' => Role::class,
                'target_id' => (string) $lockedRole->id,
                'old_data' => ['permission_names' => $oldNames],
                'new_data' => ['permission_names' => $newNames],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'is_successful' => true,
            ]);

            return 'updated';
        });

        if ($result === 'stale') {
            return response()->json([
                'success' => false,
                'message' => 'Les accès ont été modifiés par un autre administrateur. Rechargez le rôle avant de réessayer.',
                'code' => 'STALE_ROLE_VERSION',
            ], 409);
        }

        if ($result === 'invalid') {
            return $this->invalidPermissionsResponse();
        }

        return $this->staffRole();
    }

    public function roles()
    {
        $roles = Role::query()
            ->where(function ($query) {
                $query->where('name', 'admin_staff')
                    ->orWhere('name', 'like', 'admin_custom_%');
            })
            ->withCount('users')
            ->with(['permissions' => function ($query) {
                $query->orderBy('permissions.group')
                    ->orderBy('permissions.name');
            }])
            ->orderByRaw("CASE WHEN name = 'admin_staff' THEN 0 ELSE 1 END")
            ->orderBy('display_name')
            ->get()
            ->map(fn (Role $role) => $this->rolePayload($role));

        return response()->json(['success' => true, 'data' => $roles]);
    }

    public function storeRole(Request $request)
    {
        $data = $this->validateRolePayload($request);
        $name = 'admin_custom_' . Str::slug($data['slug'], '_');

        if (Role::withTrashed()->where('name', $name)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Un rôle portant cet identifiant existe déjà.',
                'code' => 'ROLE_NAME_TAKEN',
            ], 409);
        }

        $permissions = $this->resolvePermissions($data['permission_names']);
        if ($permissions === null) {
            return $this->invalidPermissionsResponse();
        }

        $role = DB::transaction(function () use ($data, $name, $permissions, $request) {
            $role = Role::create([
                'name' => $name,
                'display_name' => $data['display_name'],
                'description' => $data['description'] ?? null,
                'level' => 80,
                'is_active' => true,
                'is_system' => false,
            ]);
            $role->permissions()->sync($permissions);
            $this->logAccessChange($request, 'create_admin_role', $role, null, [
                'name' => $name,
                'display_name' => $data['display_name'],
                'permission_names' => $data['permission_names'],
            ]);

            return $role;
        });

        return response()->json([
            'success' => true,
            'data' => $this->rolePayload(Role::query()->with('permissions')->findOrFail($role->id)),
        ], 201);
    }

    public function updateRole(Request $request, int $id)
    {
        $role = Role::query()->findOrFail($id);
        $this->assertCustomRole($role);
        $data = $this->validateRolePayload($request, false);
        $permissions = $this->resolvePermissions($data['permission_names']);
        if ($permissions === null) {
            return $this->invalidPermissionsResponse();
        }

        $result = DB::transaction(function () use ($role, $data, $permissions, $request): string {
            $lockedRole = Role::query()
                ->whereKey($role->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->assertCustomRole($lockedRole);

            if ((int) $lockedRole->lock_version !== (int) $data['expected_version']) {
                return 'stale';
            }

            $oldData = [
                'display_name' => $lockedRole->display_name,
                'description' => $lockedRole->description,
                'is_active' => $lockedRole->is_active,
                'permission_names' => $lockedRole->permissions()->pluck('permissions.name')->all(),
            ];
            $preservedPermissionIds = $lockedRole->permissions()
                ->where(function ($query) {
                    $query->whereNotIn('permissions.name', AdminPermissionCatalog::assignableNames())
                        ->orWhere('permissions.is_active', false);
                })
                ->pluck('permissions.id');

            $lockedRole->update([
                'display_name' => $data['display_name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'],
            ]);
            $syncPermissionIds = collect($permissions)
                ->merge($preservedPermissionIds)
                ->unique()
                ->values();
            $lockedRole->permissions()->sync($syncPermissionIds);
            $lockedRole->forceFill([
                'lock_version' => (int) $lockedRole->lock_version + 1,
            ])->save();
            $newPermissionNames = $lockedRole->permissions()->pluck('permissions.name')->all();

            $this->logAccessChange($request, 'update_admin_role', $lockedRole, $oldData, [
                'display_name' => $data['display_name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'],
                'permission_names' => $newPermissionNames,
            ]);

            return 'updated';
        });

        if ($result === 'stale') {
            return response()->json([
                'success' => false,
                'message' => 'Ce rôle a été modifié par un autre administrateur. Rechargez-le avant de réessayer.',
                'code' => 'STALE_ROLE_VERSION',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'data' => $this->rolePayload(Role::query()->with('permissions')->findOrFail($id)),
        ]);
    }

    public function destroyRole(Request $request, int $id)
    {
        $role = Role::query()->findOrFail($id);
        $this->assertCustomRole($role);
        if ($role->users()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Retirez ce rôle du personnel avant de le supprimer.',
                'code' => 'ROLE_ASSIGNED',
            ], 409);
        }

        DB::transaction(function () use ($role, $request) {
            $oldData = $this->rolePayload($role->load('permissions'));
            $role->permissions()->detach();
            $role->delete();
            $this->logAccessChange($request, 'delete_admin_role', $role, $oldData, null);
        });

        return response()->json(['success' => true, 'message' => 'Rôle supprimé.']);
    }

    public function staff(Request $request)
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $staffRole = Role::query()->where('name', 'admin_staff')->firstOrFail();
        $query = User::query()
            ->whereHas('roles', fn ($roles) => $roles
                ->where('roles.id', $staffRole->id)
                ->where('roles.is_active', true))
            ->with(['roles' => fn ($roles) => $roles
                ->where('roles.name', 'like', 'admin_custom_%')
                ->where('roles.is_active', true)])
            ->orderBy('name');

        if (!empty($data['search'])) {
            $search = $data['search'];
            $query->where(function ($users) use ($search) {
                $users->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $staff = $query->paginate($data['per_page'] ?? 20);
        $staff->getCollection()->transform(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'account_status' => $user->account_status,
            'roles' => $user->roles->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name,
            ])->values(),
        ]);

        return response()->json(['success' => true, 'data' => $staff]);
    }

    public function updateStaffRoles(Request $request, int $userId)
    {
        $data = $request->validate([
            'role_names' => ['present', 'array', 'max:20'],
            'role_names.*' => ['required', 'string', 'distinct', 'regex:/^admin_custom_[a-z0-9_]+$/'],
        ]);

        $actor = $request->user();
        $target = User::query()->findOrFail($userId);
        if ($actor->is($target)) {
            return response()->json([
                'success' => false,
                'message' => 'Vous ne pouvez pas modifier vos propres rôles.',
                'code' => 'SELF_ROLE_CHANGE_FORBIDDEN',
            ], 403);
        }
        if (!$target->hasRole('admin_staff')) {
            return response()->json([
                'success' => false,
                'message' => 'Seuls les comptes du personnel administratif peuvent recevoir ces rôles.',
                'code' => 'NOT_ADMIN_STAFF',
            ], 422);
        }

        $roles = Role::query()
            ->whereIn('name', $data['role_names'])
            ->where('name', 'like', 'admin_custom_%')
            ->where('is_active', true)
            ->where('is_system', false)
            ->get();
        if ($roles->count() !== count($data['role_names'])) {
            return response()->json([
                'success' => false,
                'message' => 'Un ou plusieurs rôles sont indisponibles.',
                'code' => 'INVALID_ROLES',
            ], 422);
        }

        $oldNames = $target->roles()
            ->where('roles.name', 'like', 'admin_custom_%')
            ->pluck('roles.name')
            ->all();
        $newNames = $roles->pluck('name')->all();
        $oldRoleIds = $target->roles()
            ->where('roles.name', 'like', 'admin_custom_%')
            ->pluck('roles.id');

        DB::transaction(function () use ($target, $roles, $oldRoleIds, $actor, $request, $oldNames, $newNames) {
            if ($oldRoleIds->isNotEmpty()) {
                $target->roles()->detach($oldRoleIds);
            }
            foreach ($roles as $role) {
                $target->roles()->syncWithoutDetaching([
                    $role->id => ['assigned_by' => $actor->id, 'assigned_at' => now()],
                ]);
            }
            $this->logAccessChange($request, 'update_admin_staff_roles', $target, [
                'role_names' => $oldNames,
            ], [
                'role_names' => $newNames,
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => [
                'user_id' => $target->id,
                'role_names' => $newNames,
            ],
        ]);
    }

    private function permissionPayload(Permission $permission): array
    {
        $definition = AdminPermissionCatalog::all()[$permission->name] ?? [];
        $known = $definition !== [];

        return [
            'name' => $permission->name,
            'display_name' => $permission->display_name,
            'label' => $definition['label'] ?? "Permission non cataloguée : {$permission->name}",
            'group' => $permission->group,
            'action' => $permission->action,
            'sensitivity' => $definition['sensitivity'] ?? 'critical',
            'assignable' => (bool) ($definition['assignable'] ?? false),
            'legacy' => (bool) ($definition['legacy'] ?? !$known),
            'known' => $known,
            'is_active' => (bool) $permission->is_active,
        ];
    }

    private function validateRolePayload(Request $request, bool $includeSlug = true): array
    {
        $rules = [
            'display_name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'permission_names' => ['present', 'array', 'max:50'],
            'permission_names.*' => [
                'required',
                'string',
                'distinct',
                'in:' . implode(',', AdminPermissionCatalog::assignableNames()),
            ],
        ];
        if ($includeSlug) {
            $rules['slug'] = ['required', 'string', 'alpha_dash', 'max:40'];
        } else {
            $rules['is_active'] = ['required', 'boolean'];
            $rules['expected_version'] = ['required', 'integer', 'min:1'];
        }

        return $request->validate($rules);
    }

    private function resolvePermissions(array $names): ?array
    {
        $permissionIds = Permission::query()
            ->whereIn('name', $names)
            ->where('is_active', true)
            ->pluck('id');

        return $permissionIds->count() === count($names) ? $permissionIds->all() : null;
    }

    private function invalidPermissionsResponse()
    {
        return response()->json([
            'success' => false,
            'message' => 'Une ou plusieurs permissions sont indisponibles.',
            'code' => 'INVALID_PERMISSIONS',
        ], 422);
    }

    private function assertCustomRole(Role $role): void
    {
        abort_unless(
            str_starts_with($role->name, 'admin_custom_') && !$role->is_system,
            403,
            'Les rôles système ne peuvent pas être modifiés.'
        );
    }

    private function rolePayload(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'lock_version' => (int) $role->lock_version,
            'display_name' => $role->display_name,
            'description' => $role->description,
            'is_active' => (bool) $role->is_active,
            'is_system' => (bool) $role->is_system,
            'assigned_users_count' => $role->users_count ?? $role->users()->count(),
            'permissions' => $role->permissions
                ->map(fn (Permission $permission) => $this->permissionPayload($permission))
                ->values(),
        ];
    }

    private function logAccessChange(
        Request $request,
        string $action,
        Role|User $target,
        ?array $oldData,
        ?array $newData
    ): void {
        AdminLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'module' => 'users',
            'description' => 'Modification des rôles et accès du personnel administratif.',
            'target_type' => $target::class,
            'target_id' => (string) $target->getKey(),
            'old_data' => $oldData,
            'new_data' => $newData,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'is_successful' => true,
        ]);
    }
}
