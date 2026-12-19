<?php

namespace App\Http\Middleware;

use App\Support\AdminPermissionCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdminPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Non authentifié.',
                'code' => 'UNAUTHENTICATED',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (
            !$user->canAccessApplication()
            || (!$user->isAdmin() && !$user->hasRole('admin_staff'))
            || !AdminPermissionCatalog::containsAll($permissions)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Vous ne disposez pas de la permission nécessaire.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->isAdmin() || ($permissions !== [] && $user->hasAnyPermission($permissions))) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Vous ne disposez pas de la permission nécessaire.',
            'code' => 'FORBIDDEN',
        ], Response::HTTP_FORBIDDEN);
    }
}
