<?php

namespace App\Http\Middleware;

use App\Models\Admin\SecurityEvent;
use App\Support\AdminPermissionCatalog;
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

        if (!$user->canAccessApplication()) {
            return response()->json([
                'success' => false,
                'message' => 'Votre compte ne dispose plus d’un accès actif.',
                'code' => 'ACCOUNT_INACTIVE',
            ], Response::HTTP_FORBIDDEN);
        }

        $path = preg_replace('#^api/v1/admin/?#', '', $request->path());
        $method = $request->method();

        if ($user->isAdmin()) {
            // Un administrateur contourne les affectations individuelles, pas le
            // registre des modules : une route inconnue reste interdite.
            if ($this->isAdminOnlyPath($path, $method)) {
                return $next($request);
            }

            $permissions = $this->permissionsFor($path, $method);
            if ($permissions === [] || !AdminPermissionCatalog::containsAll($permissions)) {
                $this->recordDeniedAccess(
                    $request,
                    $user->id,
                    $path,
                    $permissions === [] ? null : implode('|', $permissions),
                );

                return response()->json([
                    'success' => false,
                    'message' => 'Cette route administrative n’est pas enregistrée.',
                    'code' => 'FORBIDDEN',
                ], Response::HTTP_FORBIDDEN);
            }

            return $next($request);
        }

        if (!$user->hasRole('admin_staff')) {
            $this->recordDeniedAccess($request, $user->id, $request->path());
            return response()->json([
                'success' => false,
                'message' => 'Un accès réservé au personnel administratif est requis.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        if (str_starts_with($path, 'access/') || preg_match('#^users/[^/]+/role$#', $path)) {
            $this->recordDeniedAccess($request, $user->id, $path);
            return response()->json([
                'success' => false,
                'message' => 'Cette action est réservée aux administrateurs.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        $permissions = $this->permissionsFor($path, $method);

        if (
            $permissions === []
            || !AdminPermissionCatalog::containsAll($permissions)
            || !$user->hasAnyPermission($permissions)
        ) {
            $this->recordDeniedAccess(
                $request,
                $user->id,
                $path,
                $permissions === [] ? null : implode('|', $permissions),
            );
            return response()->json([
                'success' => false,
                'message' => 'Vous ne disposez pas de la permission nécessaire.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    private function isAdminOnlyPath(string $path, string $method): bool
    {
        if (preg_match('#^access/(?:permissions|staff-role|roles|staff)$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                || ($path === 'access/roles' && $method === 'POST');
        }

        if ($path === 'access/staff-role/permissions') {
            return $method === 'PUT';
        }

        if (preg_match('#^access/roles/\\d+$#', $path)) {
            return in_array($method, ['PUT', 'DELETE'], true);
        }

        if (preg_match('#^access/staff/\\d+/roles$#', $path)) {
            return $method === 'PUT';
        }

        return false;
    }

    /**
     * Retourne les permissions acceptées pour une route, dans l'ordre
     * canonique puis compatibilité historique pendant la migration.
     *
     * @return array<int, string>
     */
    private function permissionsFor(string $path, string $method): array
    {
        $path = trim($path, '/');

        if (preg_match('#^visits/\\d+/history$#', $path)) return ['admin.visits.view_history'];
        if (preg_match('#^visits/\\d+/disputes$#', $path)) return $method === 'POST' ? ['admin.visit_disputes.open'] : ['admin.visit_disputes.view'];
        if (preg_match('#^visits/\\d+$#', $path)) return ['admin.visits.view_details'];
        if ($path === 'visits') return ['admin.visits.view'];
        if (preg_match('#^visit-disputes(?:/.*)?$#', $path)) {
            if (preg_match('#^visit-disputes/\\d+/assignment$#', $path)) return ['admin.visit_disputes.assign'];
            if (preg_match('#^visit-disputes/\\d+/requests(?:/evidence)?$#', $path)) return ['admin.visit_disputes.request_information'];
            if (preg_match('#^visit-disputes/\\d+/dismiss$#', $path)) return ['admin.visit_disputes.resolve'];
            if (preg_match('#^visit-disputes/\\d+/resolve$#', $path)) return ['admin.visit_disputes.resolve'];
            if (preg_match('#^visit-disputes/\\d+/escalate$#', $path)) return ['admin.visit_disputes.escalate'];
            if (preg_match('#^visit-disputes/\\d+/evidences/\\d+/download$#', $path)) return ['admin.visit_disputes.view_evidence'];
            return ['admin.visit_disputes.view'];
        }

        if (preg_match('#^listing-reviews/\\d+/history$#', $path)) {
            return ['admin.listing_reviews.view_history'];
        }
        if (preg_match('#^listing-reviews/\\d+/reports$#', $path)) {
            return ['admin.listing_reviews.view_reports', 'admin.listing_reviews.view', 'moderate-review'];
        }
        if (preg_match('#^listing-reviews/\\d+/moderation$#', $path)) {
            return ['admin.listing_reviews.moderate', 'moderate-review'];
        }
        if (preg_match('#^listing-reviews/\\d+$#', $path)) {
            return ['admin.listing_reviews.view_details', 'admin.listing_reviews.view', 'moderate-review'];
        }
        if ($path === 'listing-reviews') {
            return ['admin.listing_reviews.view', 'moderate-review'];
        }
        if (preg_match('#^listing-review-reports(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? ['admin.listing_reviews.view_reports', 'admin.listing_reviews.view', 'moderate-review']
                : ['admin.listing_reviews.moderate', 'moderate-review'];
        }

        $mappedPermission = $this->permissionFor($path, $method);

        if (
            $mappedPermission === 'admin.reports.view'
            && ($path === 'dashboard' || preg_match('#^dashboard/.*$#', $path))
        ) {
            return ['admin.dashboard.view', 'admin.reports.view'];
        }

        if (
            preg_match('#^notifications(?:/.*)?$#', $path)
            && in_array($method, ['GET', 'HEAD'], true)
        ) {
            return ['admin.notifications.view', 'admin.notifications.manage'];
        }

        if (preg_match('#^legal-documents(?:/.*)?$#', $path)) {
            if (preg_match('#^legal-documents/[^/]+/approve$#', $path)) {
                return ['admin.legal.approve'];
            }
            if (preg_match('#^legal-documents/[^/]+/(?:publish|unpublish)$#', $path)) {
                return ['admin.legal.publish'];
            }

            return in_array($method, ['GET', 'HEAD'], true)
                ? [
                    'admin.content.view',
                    'admin.legal.manage',
                    'admin.legal.approve',
                    'admin.legal.publish',
                ]
                : ['admin.content.manage', 'admin.legal.manage'];
        }

        if (preg_match('#^(?:faqs?|faq-categories)(?:/.*)?$#', $path)) {
            if (preg_match('#^(?:faqs?|faq-categories)/[^/]+/(?:publish|unpublish)$#', $path)) {
                return ['admin.faq.publish'];
            }

            return in_array($method, ['GET', 'HEAD'], true)
                ? ['admin.content.view', 'admin.faq.manage']
                : ['admin.content.manage', 'admin.faq.manage'];
        }

        return $mappedPermission ? [$mappedPermission] : [];
    }

    private function permissionFor(string $path, string $method): ?string
    {
        $path = trim($path, '/');

        if (preg_match('#^listing-review-reports(?:/.*)?$#', $path)) {
            return 'moderate-review';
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
        if (preg_match('#^users/[^/]+/(?:suspend|deactivate)$#', $path)) {
            return 'admin.users.suspend';
        }
        if (preg_match('#^users/[^/]+/(?:ban|unban)$#', $path)) {
            return 'admin.users.ban';
        }
        if (preg_match('#^users/[^/]+/(?:activate|unsuspend)$#', $path)) {
            return 'admin.users.update';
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
        if (preg_match('#^annonces(?:/[^/]+(?:/moderation)?)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? 'admin.listings.view'
                : 'admin.listings.manage';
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
