<?php

namespace App\Http\Middleware;

use App\Services\Admin\AdminAuditService;
use App\Support\AdminPermissionCatalog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdminPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            $this->recordDenied($request, null, $permissions, 'unauthenticated');

            return response()->json([
                'success' => false,
                'message' => 'Non authentifié.',
                'code' => 'UNAUTHENTICATED',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (!$user->canAccessApplication()) {
            $this->recordDenied($request, $user, $permissions, 'account_inactive');

            return response()->json([
                'success' => false,
                'message' => 'Votre compte ne dispose plus d’un accès actif.',
                'code' => 'ACCOUNT_INACTIVE',
            ], Response::HTTP_FORBIDDEN);
        }

        if (
            (!$user->isAdmin() && !$user->hasRole('admin_staff'))
            || !AdminPermissionCatalog::containsAll($permissions)
        ) {
            $this->recordDenied($request, $user, $permissions, 'invalid_admin_profile_or_permission');
            return response()->json([
                'success' => false,
                'message' => 'Vous ne disposez pas de la permission nécessaire.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->isAdmin() || ($permissions !== [] && $user->hasAnyPermission($permissions))) {
            return $next($request);
        }

        $this->recordDenied($request, $user, $permissions, 'permission_missing');

        return response()->json([
            'success' => false,
            'message' => 'Vous ne disposez pas de la permission nécessaire.',
            'code' => 'FORBIDDEN',
        ], Response::HTTP_FORBIDDEN);
    }

    private function recordDenied(
        Request $request,
        ?User $user,
        array $permissions,
        string $reason,
    ): void {
        try {
            app(AdminAuditService::class)->recordSecurityEvent(
                $request,
                $user,
                'admin_permission_denied',
                'warning',
                'Une requête administrative a été refusée par le contrôle de permission.',
                [
                    'path' => $request->path(),
                    'required_permissions' => array_values($permissions),
                    'reason' => $reason,
                ],
            );
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
