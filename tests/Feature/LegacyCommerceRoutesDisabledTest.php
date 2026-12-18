<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LegacyCommerceRoutesDisabledTest extends TestCase
{
    public function test_legacy_shoppro_commerce_routes_are_not_registered_by_default(): void
    {
        config(['legacy.commerce_enabled' => false]);

        $uris = collect(Route::getRoutes())
            ->map(fn ($route) => $route->uri())
            ->all();

        foreach ([
            'api/v1/products',
            'api/v1/categories',
            'api/v1/brands',
            'api/v1/stores',
            'api/v1/orders',
            'api/v1/reviews',
            'api/v1/driver/shipments',
            'api/v1/admin/products',
            'api/v1/admin/categories',
            'api/v1/admin/brands',
            'api/v1/admin/sellers',
            'api/v1/admin/kyc',
            'api/v1/admin/reports/sellers',
            'api/v1/admin/dashboard/sales-by-day',
            'api/v1/admin/orders',
            'api/v1/admin/reviews',
            'api/v1/admin/stocks',
            'api/v1/admin/promotions',
            'api/v1/admin/stats/products',
            'api/v1/seller/profile',
            'api/v1/seller/dashboard',
            'api/v1/seller/products',
            'api/v1/seller/orders',
            'api/v1/seller/payouts',
            'api/v1/auth/register/seller',
        ] as $legacyUri) {
            $this->assertNotContains(
                $legacyUri,
                $uris,
                "La route commerciale héritée {$legacyUri} ne doit pas être exposée.",
            );
        }
    }

    public function test_logefacile_real_estate_routes_remain_registered(): void
    {
        foreach ([
            'api/v1/proprietaires',
            'api/v1/annonces',
            'api/v1/annonces/categories',
            'api/v1/annonces/suggestions',
            'api/v1/owner/listings',
            'api/v1/owner/visits',
            'api/v1/me/favoris',
            'api/v1/me/visits',
            'api/v1/admin/annonces',
            'api/v1/admin/dashboard',
        ] as $logefacileUri) {
            $this->assertContains(
                $logefacileUri,
                collect(Route::getRoutes())->map(fn ($route) => $route->uri())->all(),
                "La route LogeFacile {$logefacileUri} doit rester disponible.",
            );
        }
    }
}
