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

        $path = preg_replace('#^api/v1/admin/?#', '', $request->path());
        $method = $request->method();

        // Les permissions administratives personnalisées sont réservées aux
        // comptes portant aussi le rôle système admin_staff.
        if (!$user->hasRole('admin_staff')) {
            $this->recordDeniedAccess($request, $user->id, $path);
            return response()->json([
                'success' => false,
                'message' => 'Cette ressource est réservée au personnel administratif.',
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

        if (str_starts_with($path, 'legal-documents') && in_array($method, ['GET', 'HEAD'], true)) {
            $legalReadPermissions = [
                'admin.content.view',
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

        $permissions = $this->permissionsFor($path, $method, $request);

        if ($permissions === [] || ! $user->hasAnyPermission($permissions)) {
            $this->recordDeniedAccess($request, $user->id, $path, implode('|', $permissions));
            return response()->json([
                'success' => false,
                'message' => 'Vous ne disposez pas de la permission nécessaire.',
                'code' => 'FORBIDDEN',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    /**
     * Plusieurs permissions peuvent autoriser la même lecture pendant la
     * migration des anciens identifiants vers la matrice LogeFacile.
     *
     * @return array<int, string>
     */
    private function permissionsFor(string $path, string $method, ?Request $request = null): array
    {
        $path = trim($path, '/');

        if (preg_match('#^visits/\\d+/history$#', $path)) {
            return ['admin.visits.view_history'];
        }
        if (preg_match('#^visits/\\d+/disputes$#', $path)) {
            return $method === 'POST' ? ['admin.visit_disputes.open'] : ['admin.visit_disputes.view'];
        }
        if (preg_match('#^visits/\\d+$#', $path)) {
            return ['admin.visits.view_details'];
        }
        if ($path === 'visits/stats') {
            return ['admin.visits.view'];
        }
        if ($path === 'visits') {
            return ['admin.visits.view'];
        }
        if ($path === 'visit-disputes/escalation-recipients') {
            return ['admin.visit_disputes.escalate'];
        }
        if (preg_match('#^visit-disputes(?:/.*)?$#', $path)) {
            if (preg_match('#^visit-disputes/\\d+/assignment$#', $path)) return ['admin.visit_disputes.assign'];
            if (preg_match('#^visit-disputes/\\d+/requests(?:/evidence)?$#', $path)) return ['admin.visit_disputes.request_information'];
            if (preg_match('#^visit-disputes/\\d+/(?:dismiss|resolve)$#', $path)) return ['admin.visit_disputes.resolve'];
            if (preg_match('#^visit-disputes/\\d+/escalate$#', $path)) return ['admin.visit_disputes.escalate'];
            if (preg_match('#^visit-disputes/\\d+/evidences/\\d+/download$#', $path)) return ['admin.visit_disputes.view_evidence'];
            return ['admin.visit_disputes.view'];
        }

        if (in_array($method, ['GET', 'HEAD'], true) && (
            $path === 'dashboard' || str_starts_with($path, 'dashboard/')
        )) {
            return ['admin.dashboard.view', 'admin.reports.view'];
        }

        if (preg_match('#^owners(?:/.*)?$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.owners.view'];
        }

        if (preg_match('#^visits(?:/.*)?$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.visits.view'];
        }

        if (preg_match('#^listing-reviews/\\d+/history$#', $path)) {
            return ['admin.listing_reviews.view_history', 'moderate-review'];
        }
        if (preg_match('#^listing-reviews/\\d+/reports$#', $path)) {
            return ['admin.listing_reviews.view_reports', 'moderate-review'];
        }
        if (preg_match('#^listing-reviews/\\d+/moderation$#', $path)) {
            return match ($request?->input('action')) {
                'hide' => ['admin.listing_reviews.hide', 'moderate-review'],
                'restore' => ['admin.listing_reviews.restore', 'moderate-review'],
                default => ['admin.listing_reviews.moderate', 'moderate-review'],
            };
        }
        if (preg_match('#^listing-reviews/\\d+$#', $path)) {
            return ['admin.listing_reviews.view_details', 'moderate-review'];
        }
        if ($path === 'listing-reviews') {
            return ['admin.listing_reviews.view', 'moderate-review'];
        }

        if (preg_match('#^listing-review-reports(?:/.*)?$#', $path)) {
            if (in_array($method, ['GET', 'HEAD'], true)) {
                return ['admin.listing_reviews.view_reports', 'moderate-review'];
            }

            return match ($request?->input('decision')) {
                'hide' => ['admin.listing_reviews.hide', 'moderate-review'],
                'keep' => ['admin.listing_reviews.moderate', 'admin.listing_reviews.restore', 'moderate-review'],
                default => ['admin.listing_reviews.moderate', 'moderate-review'],
            };
        }
        if (preg_match('#^owner-verifications/agents$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.owners.verification.view'];
        }
        if (preg_match('#^owner-verifications(?:/stats)?$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.owners.verification.view'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/history$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.owners.verification.history.view'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.owners.verification.view'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/documents/[^/]+/download$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.owners.verification.documents.download'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/documents/[^/]+$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.owners.verification.documents.view'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/documents/[^/]+/review$#', $path) && $method === 'PATCH') {
            return ['admin.owners.verification.review'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/assign$#', $path)) {
            return ['admin.owners.verification.assign'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/start-review$#', $path)) {
            return ['admin.owners.verification.review'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/request-correction$#', $path)) {
            return ['admin.owners.verification.correct'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/request-reverification$#', $path)) {
            return ['admin.owners.verification.reverify'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/approve$#', $path)) {
            return ['admin.owners.verification.approve'];
        }
        if (preg_match('#^owner-verifications/cases/[^/]+/reject$#', $path)) {
            return ['admin.owners.verification.reject'];
        }

        if ($path === 'support/agents' && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.support.view'];
        }

        if (preg_match('#^support/tickets(?:/.*)?$#', $path)) {
            if (preg_match('#^support/tickets/[^/]+(?:/messages/[^/]+)?/attachment$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
                return ['admin.support.view_attachments', 'admin.support.manage'];
            }
            if (preg_match('#^support/tickets/[^/]+/assign$#', $path) && $method === 'POST') {
                return ['admin.support.assign', 'admin.support.manage'];
            }
            if (preg_match('#^support/tickets/[^/]+/priority$#', $path) && in_array($method, ['PATCH', 'PUT'], true)) {
                return ['admin.support.change_priority', 'admin.support.manage'];
            }
            if (preg_match('#^support/tickets/[^/]+/messages$#', $path) && $method === 'POST') {
                return ['admin.support.reply'];
            }
            if (preg_match('#^support/tickets/[^/]+/status$#', $path) && in_array($method, ['PATCH', 'PUT'], true)) {
                return match ($request?->input('status')) {
                    'resolved' => ['admin.support.resolve', 'admin.support.manage'],
                    'closed' => ['admin.support.close', 'admin.support.manage'],
                    'reopened' => ['admin.support.reopen', 'admin.support.manage'],
                    default => ['admin.support.change_status', 'admin.support.manage'],
                };
            }
            return in_array($method, ['GET', 'HEAD'], true)
                ? ['admin.support.view']
                : [];
        }

        if ($path === 'reports/properties/export' && $method === 'GET') {
            return ['admin.reports.export'];
        }
        if ($path === 'reports/properties' && in_array($method, ['GET', 'HEAD'], true)) {
            return match ($request?->query('report', 'overview')) {
                'users' => ['admin.reports.view', 'admin.users.view'],
                'listings' => ['admin.reports.view', 'admin.listings.view'],
                'visits' => ['admin.reports.view', 'admin.visits.view'],
                'reviews' => ['admin.reports.view', 'admin.listing_reviews.view'],
                'support' => ['admin.reports.view', 'admin.support.view'],
                default => ['admin.reports.view', 'admin.dashboard.view'],
            };
        }

        if (preg_match('#^notifications/campaigns/[^/]+/recipients$#', $path)) {
            return [
                'admin.notifications.campaigns.view_recipients',
                'admin.notifications.campaigns.manage',
                'admin.notifications.broadcast',
            ];
        }
        if (preg_match('#^notifications/campaigns/[^/]+/(?:approve|reject-review|cancel|retry)$#', $path)) {
            return ['admin.notifications.broadcast'];
        }
        if (preg_match('#^notifications/campaigns/[^/]+/(?:send|schedule)$#', $path)) {
            return ['admin.notifications.broadcast'];
        }
        if (preg_match('#^notifications/campaigns/[^/]+/preview$#', $path)) {
            return [
                'admin.notifications.campaigns.preview',
                'admin.notifications.campaigns.manage',
                'admin.notifications.broadcast',
            ];
        }
        if (preg_match('#^notifications/campaigns(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? [
                    'admin.notifications.campaigns.view',
                    'admin.notifications.campaigns.manage',
                    'admin.notifications.manage',
                    'admin.notifications.broadcast',
                ]
                : ['admin.notifications.campaigns.manage', 'admin.notifications.manage'];
        }
        if (preg_match('#^notifications(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? ['admin.notifications.view', 'admin.notifications.manage']
                : ['admin.notifications.manage'];
        }

        if (preg_match('#^(?:faqs?|faq-categories)(?:/.*)?$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.content.view', 'admin.faq.manage'];
        }

        if (str_starts_with($path, 'legal-documents') && in_array($method, ['GET', 'HEAD'], true)) {
            return [
                'admin.content.view',
                'admin.legal.manage',
                'admin.legal.approve',
                'admin.legal.publish',
            ];
        }

        if (in_array($path, ['annonces', 'annonces/stats'], true) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.listings.view', 'admin.listings.manage'];
        }
        if (preg_match('#^annonces/\\d+$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.listings.view_details', 'admin.listings.manage'];
        }
        if (preg_match('#^annonces/\\d+/history$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.listings.history.view', 'admin.listings.manage'];
        }
        if (preg_match('#^annonces/\\d+/reports$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.listings.reports.view', 'admin.listings.manage'];
        }
        if (preg_match('#^annonces/\\d+/moderation$#', $path) && in_array($method, ['PATCH', 'PUT'], true)) {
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
                'mark_compliant', 'start_review' => ['admin.listings.review', 'admin.listings.manage'],
                'flag' => ['admin.listings.flag', 'admin.listings.manage'],
                'remove' => ['admin.listings.remove', 'admin.listings.manage'],
                'reinstate' => ['admin.listings.reinstate', 'admin.listings.manage'],
                default => [],
            };
        }
        if (preg_match('#^listing-reports(?:/\\d+)?$#', $path) && in_array($method, ['GET', 'HEAD'], true)) {
            return ['admin.listings.reports.view', 'admin.listings.manage'];
        }
        if (preg_match('#^listing-reports/\\d+/(?:assign|resolve|dismiss)$#', $path) && $method === 'POST') {
            return ['admin.listings.reports.manage', 'admin.listings.manage'];
        }

        if (preg_match('#^annonces/[^/]+/moderation$#', $path) && in_array($method, ['PATCH', 'PUT'], true)) {
            return ['admin.listings.moderate', 'admin.listings.manage'];
        }

        if (preg_match('#^settings(?:/.*)?$#', $path)) {
            return in_array($method, ['GET', 'HEAD'], true)
                ? [
                    'admin.settings.view',
                    'admin.settings.history.view',
                    'admin.settings.general.view',
                    'admin.settings.real_estate.view',
                    'admin.settings.communication.view',
                    'admin.settings.security.view',
                ]
                : [
                    'admin.settings.update',
                    'admin.settings.general.update',
                    'admin.settings.real_estate.update',
                    'admin.settings.communication.update',
                    'admin.settings.security.update',
                ];
        }

        $legacyPermission = $this->permissionFor($path, $method);
        return $legacyPermission === null ? [] : [$legacyPermission];
    }

    private function permissionFor(string $path, string $method): ?string
    {
        $path = trim($path, '/');

        if (preg_match('#^listing-review-reports(?:/.*)?$#', $path)) {
            return 'admin.reviews.moderate';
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

        if (preg_match('#^audit/(?:logs|security|technical)$#', $path) && $method === 'GET') {
            return 'admin.audit.view';
        }
        if ($path === 'audit/logs/export' && $method === 'GET') {
            return 'admin.audit.export';
        }

        if (preg_match('#^legal-documents(?:/.*)?$#', $path)) {
            if (preg_match('#^legal-documents/[^/]+/(?:approve|request-changes)$#', $path)) {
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
