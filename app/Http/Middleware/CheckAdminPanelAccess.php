<?php

namespace App\Http\Middleware;

use App\Models\Admin\SecurityEvent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdminPanelAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Non authentifié.',
                'code' => 'UNAUTHENTICATED',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        if (! $user->hasRole('admin_staff')) {
            $this->recordDeniedAccess($request, $user->id, $request->path());
            return response()->json([
                'success' => false,
                'message' => 'L’accès au backoffice est réservé au personnel administratif.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        $path = preg_replace('#^api/v1/admin/?#', '', $request->path());
        $method = $request->method();
        if (str_starts_with($path, 'access/')) {
            $this->recordDeniedAccess($request, $user->id, $path);
            return response()->json([
                'success' => false,
                'message' => 'Cette action est réservée aux administrateurs.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        if (str_starts_with($path, 'legal-documents') && in_array($method, ['GET', 'HEAD'], true)) {
            $legalReadPermissions = [
                'admin.legal.manage',
                'admin.legal.approve',
                'admin.legal.publish',
            ];
            foreach ($legalReadPermissions as $legalPermission) {
                if ($user->hasPermission($legalPermission)) {
                    return $next($request);
                }
            }
            $this->recordDeniedAccess($request, $user->id, $path, implode('|', $legalReadPermissions));
            return response()->json([
                'success' => false,
                'message' => 'Vous ne disposez pas de la permission nécessaire.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        $permission = $this->permissionFor($path, $method, $request);
        $hasPermission = $permission !== null && $user->hasPermission($permission);
        if (! $hasPermission && $permission !== null && str_starts_with($permission, 'admin.listings.')) {
            $hasPermission = $user->hasPermission('admin.listings.manage');
        }

        if (!$permission || !$hasPermission) {
            $this->recordDeniedAccess($request, $user->id, $path, $permission);
            return response()->json([
                'success' => false,
                'message' => 'Vous ne disposez pas de la permission nécessaire.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    private function permissionFor(string $path, string $method, ?Request $request = null): ?string
    {
        $path = trim($path, '/');

        if (preg_match('#^listing-review-reports(?:/.*)?$#', $path)) {
            return 'moderate-review';
        }

        if ($path === 'owner-verifications/agents' && $method === 'GET') {
            return 'admin.owners.verification.view';
        }
        if (preg_match('#^owner-verifications(?:/stats)?$#', $path) && $method === 'GET') {
            return 'admin.owners.verification.view';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+(?:/history)?$#', $path) && $method === 'GET') {
            return 'admin.owners.verification.view';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/documents/[^/]+/download$#', $path) && $method === 'GET') {
            return 'admin.owners.verification.documents.download';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/documents/[^/]+$#', $path) && $method === 'GET') {
            return 'admin.owners.verification.documents.view';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/documents/[^/]+/review$#', $path)) {
            return 'admin.owners.verification.review';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/assign$#', $path)) {
            return 'admin.owners.verification.assign';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/start-review$#', $path)) {
            return 'admin.owners.verification.review';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/request-correction$#', $path)) {
            return 'admin.owners.verification.correct';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/approve$#', $path)) {
            return 'admin.owners.verification.approve';
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/reject$#', $path)) {
            return 'admin.owners.verification.reject';
        }

        if (preg_match('#^sellers(?:/[^/]+)?$#', $path) && $method === 'GET') {
            return 'admin.sellers.view';
        }
        if (preg_match('#^sellers/[^/]+/history$#', $path) && $method === 'GET') {
            return 'admin.sellers.history';
        }
        if (preg_match('#^sellers/[^/]+$#', $path) && in_array($method, ['PUT', 'PATCH'], true)) {
            return 'admin.sellers.update';
        }
        if (preg_match('#^sellers/[^/]+/(?:suspend|deactivate)$#', $path)) {
            return 'admin.sellers.suspend';
        }
        if (preg_match('#^sellers/[^/]+/(?:unsuspend|activate)$#', $path)) {
            return 'admin.sellers.activate';
        }
        if (preg_match('#^sellers/[^/]+/feature$#', $path)) {
            return 'admin.sellers.feature';
        }

        if (preg_match('#^kyc(?:/stats)?$#', $path) && $method === 'GET') {
            return 'admin.kyc.view';
        }
        if (preg_match('#^kyc/[^/]+(?:/history)?$#', $path) && $method === 'GET') {
            return 'admin.kyc.view';
        }
        if (preg_match('#^kyc/[^/]+/documents/[^/]+$#', $path) && $method === 'GET') {
            return 'admin.kyc.view_sensitive';
        }
        if (preg_match('#^kyc/[^/]+/identity-number$#', $path) && $method === 'GET') {
            return 'admin.kyc.view_sensitive';
        }
        if (preg_match('#^kyc/[^/]+/claim$#', $path)) {
            return 'admin.kyc.review';
        }
        if (preg_match('#^kyc/[^/]+/request-correction$#', $path)) {
            return 'admin.kyc.review';
        }
        if (preg_match('#^kyc/[^/]+/approve$#', $path)) {
            return 'admin.kyc.approve';
        }
        if (preg_match('#^kyc/[^/]+/reject$#', $path)) {
            return 'admin.kyc.reject';
        }

        if (preg_match('#^access/(?:permissions|staff-role)$#', $path) && $method === 'GET') {
            return 'admin.users.manage_permissions';
        }
        if ($path === 'access/staff-role/permissions' && $method === 'PUT') {
            return 'admin.users.manage_permissions';
        }

        if (preg_match('#^users(?:/stats(?:/count|/by-role)?|/recent)?$#', $path) && $method === 'GET') {
            return 'admin.users.view';
        }
        if (preg_match('#^users/by-email/[^/]+$#', $path) && $method === 'GET') {
            return 'admin.users.view';
        }
        if (preg_match('#^users/[^/]+$#', $path) && $method === 'GET') {
            return 'admin.users.view';
        }
        if (preg_match('#^users$#', $path) && $method === 'POST') {
            return 'admin.users.create';
        }
        if (preg_match('#^users/[^/]+/role$#', $path)) {
            return 'admin.users.manage_roles';
        }
        if (preg_match('#^users/[^/]+/activity$#', $path)) {
            return 'admin.users.view_activity';
        }
        if (preg_match('#^users/[^/]+/suspend$#', $path)) {
            return 'admin.users.suspend';
        }
        if (preg_match('#^users/[^/]+/deactivate$#', $path)) {
            return 'admin.users.deactivate';
        }
        if (preg_match('#^users/[^/]+/(?:ban|unban)$#', $path)) {
            return 'admin.users.ban';
        }
        if (preg_match('#^users/[^/]+/activate$#', $path)) {
            return 'admin.users.activate';
        }
        if (preg_match('#^users/[^/]+/unsuspend$#', $path)) {
            return 'admin.users.suspend';
        }
        if (preg_match('#^users/[^/]+/restore$#', $path)) {
            return 'admin.users.restore';
        }
        if (preg_match('#^users/[^/]+$#', $path) && $method === 'DELETE') {
            return 'admin.users.delete';
        }
        if (preg_match('#^users/[^/]+/avatar$#', $path)) {
            return 'admin.users.update';
        }
        if (preg_match('#^users/[^/]+$#', $path) && in_array($method, ['PUT', 'PATCH'], true)) {
            return 'admin.users.update';
        }
        if (preg_match('#^products(?:/[^/]+(?:/(?:history|images(?:/[^/]+)?|restore))?)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true) ? 'admin.products.view' : 'admin.products.manage';
        }
        if (preg_match('#^(?:categories|brands)(?:/[^/]+)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true) ? 'admin.catalog.view' : 'admin.catalog.manage';
        }
        if (preg_match('#^orders(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true) ? 'admin.orders.view' : 'admin.orders.manage';
        }
        if (preg_match('#^stocks(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true) ? 'admin.stocks.view' : 'admin.stocks.adjust';
        }

        if (preg_match('#^settings(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? 'admin.settings.view'
                : 'admin.settings.update';
        }

        if (preg_match('#^audit/(?:logs|security|technical)$#', $path) && $method === 'GET') {
            return 'admin.audit.view';
        }
        if ($path === 'audit/logs/export' && $method === 'GET') {
            return 'admin.audit.export';
        }

        if (preg_match('#^legal-documents(?:/.*)?$#', $path)) {
            if (preg_match('#^legal-documents/[^/]+/approve$#', $path)) {
                return 'admin.legal.approve';
            }
            if (preg_match('#^legal-documents/[^/]+/(?:publish|unpublish)$#', $path)) {
                return 'admin.legal.publish';
            }

            return in_array($method, ['GET', 'HEAD'], true)
                ? 'admin.legal.manage'
                : 'admin.legal.manage';
        }

        if (preg_match('#^(?:faqs?|faq-categories)(?:/.*)?$#', $path)) {
            if (preg_match('#^(?:faqs?|faq-categories)/[^/]+/(?:publish|unpublish)$#', $path)) {
                return 'admin.faq.publish';
            }

            return 'admin.faq.manage';
        }

        if (preg_match('#^notifications/campaigns/[^/]+/(?:send|schedule)$#', $path)) {
            return 'admin.notifications.broadcast';
        }
        if (preg_match('#^notifications/campaigns(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? 'admin.notifications.manage'
                : 'admin.notifications.manage';
        }
        if (preg_match('#^notifications(?:/.*)?$#', $path)) {
            return 'admin.notifications.manage';
        }

        if (preg_match('#^dashboard/(?:sales-report|performance)$#', $path)) {
            return 'admin.reports.financial';
        }
        if (preg_match('#^reports/(?:sellers|products|customers)$#', $path)) {
            return 'admin.reports.financial';
        }
        if ($path === 'reports/operations') {
            return 'admin.reports.view';
        }
        if (preg_match('#^dashboard/.*$#', $path)) {
            return 'admin.reports.view';
        }
        if ($path === 'dashboard') {
            return 'admin.reports.view';
        }
        if ($path === 'listing-reports' && in_array($method, ['GET', 'HEAD'], true)) {
            return 'admin.listings.reports.view';
        }
        if (preg_match('#^listing-reports/\\d+$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return 'admin.listings.reports.view';
        }
        if (preg_match('#^listing-reports/\\d+/(?:assign|resolve|dismiss)$#', $path) && $method === 'POST') {
            return 'admin.listings.reports.manage';
        }
        if (in_array($path, ['annonces', 'annonces/stats'], true) && in_array($method, ['GET', 'HEAD'], true)) {
            return 'admin.listings.view';
        }
        if (preg_match('#^annonces/\\d+$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return 'admin.listings.view_details';
        }
        if (preg_match('#^annonces/\\d+/history$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return 'admin.listings.history.view';
        }
        if (preg_match('#^annonces/\\d+/reports$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return 'admin.listings.reports.view';
        }
        if (preg_match('#^annonces/\\d+/moderation$#', $path) && $method === 'PATCH') {
            $action = $request?->input('action');
            if ($action === null) {
                $action = match ($request?->input('moderation_status')) {
                    'normal' => 'mark_compliant',
                    'flagged' => 'flag',
                    'removed' => 'remove',
                    default => null,
                };
            }

            return match ($action) {
                'mark_compliant', 'start_review' => 'admin.listings.review',
                'flag' => 'admin.listings.flag',
                'remove' => 'admin.listings.remove',
                'reinstate' => 'admin.listings.reinstate',
                default => null,
            };
        }
        if (preg_match('#^banners(?:/[^/]+)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? 'admin.banners.view'
                : 'admin.banners.manage';
        }

        return null;
    }

    private function recordDeniedAccess(Request $request, int $userId, string $path, ?string $permission = null): void
    {
        SecurityEvent::create([
            'user_id' => $userId,
            'event_type' => 'admin_access_denied',
            'severity' => 'warning',
            'description' => 'Accès administratif refusé.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'metadata' => [
                'path' => $path,
                'required_permission' => $permission,
            ],
            'created_at' => now(),
        ]);
    }
}
