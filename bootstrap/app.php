<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // ============================================
        // ALIAS DES MIDDLEWARES
        // ============================================
        $middleware->alias([
            'role'          => \App\Http\Middleware\CheckRole::class,
            'user.active'   => \App\Http\Middleware\EnsureUserIsActive::class,
            'seller.active' => \App\Http\Middleware\EnsureSellerIsActive::class,
            'ownership'     => \App\Http\Middleware\EnsureSellerOwnership::class,
            'admin.panel'   => \App\Http\Middleware\CheckAdminPanelAccess::class,
            'admin.permission' => \App\Http\Middleware\CheckAdminPermission::class,
        ]);

        // ============================================
        // REDIRECTION INVITÉS (API → JSON 401)
        // ============================================
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }
            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // 401 JSON pour l'API
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Non authentifié. Veuillez vous connecter.',
                ], 401);
            }
        });

        // 422 JSON pour les erreurs de validation
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    // Rendre la première cause exploitable par Flutter sans exposer
                    // de détails internes ni supprimer le tableau complet des erreurs.
                    'message' => collect($e->errors())->flatten()->first()
                        ?: 'Erreur de validation.',
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        // 403 JSON pour les AuthorizationException (Policies)
        $exceptions->render(function (\Illuminate\Auth\Access\AuthorizationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'Accès refusé.',
                    'code'    => 'FORBIDDEN',
                ], 403);
            }
        });

        // 404 JSON pour ModelNotFoundException
        $exceptions->render(function (\Illuminate\Database\Eloquent\ModelNotFoundException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ressource introuvable.',
                    'code'    => 'NOT_FOUND',
                ], 404);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ressource introuvable.',
                    'code'    => 'NOT_FOUND',
                ], 404);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'La requête ne peut pas être traitée.',
                    'code' => $e->getStatusCode() === 409 ? 'CONFLICT' : 'HTTP_ERROR',
                ], $e->getStatusCode(), $e->getHeaders());
            }
        });

        // 500 JSON avec message détaillé pour l'API (SEULEMENT EN LOCAL)
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (($request->is('api/*') || $request->expectsJson()) && config('app.debug')) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ], 500);
            }
        });
    })->create();