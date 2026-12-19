<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

// Models
use App\Models\User;
use App\Models\Catalog\Product;
use App\Models\Catalog\Stock;
use App\Models\Order\Order;
use App\Models\Marketing\Promotion;
use App\Models\Review\Review;
use App\Models\Seller\SellerPayout;
use App\Models\Listing;
use App\Models\Support\Notification;
use App\Models\Visit;
use App\Models\ListingReview;
use App\Models\Order\OrderItem;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationDocument;

// Policies
use App\Policies\ProductPolicy;
use App\Policies\StockPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PromotionPolicy;
use App\Policies\ReviewPolicy;
use App\Policies\PayoutPolicy;
use App\Policies\ListingPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\VisitPolicy;
use App\Policies\ListingReviewPolicy;
use App\Policies\OwnerVerificationCasePolicy;
use App\Policies\OwnerVerificationDocumentPolicy;

// Observers
use App\Observers\UserObserver;
use App\Observers\OrderItemObserver;
use App\Observers\StockObserver;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('owner-verification-actions', function (Request $request) {
            return Limit::perMinute(30)->by('owner-verification:' . ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('owner-verification-upload', function (Request $request) {
            return Limit::perMinute(8)->by('owner-verification-upload:' . ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('auth', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $credentialKey = hash('sha256', $email . '|' . (string) $request->ip());

            return [
                Limit::perMinute(30)->by('auth-ip:' . $request->ip()),
                Limit::perMinute(5)->by('auth-credential:' . $credentialKey),
            ];
        });

        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Review::class, ReviewPolicy::class);
        Gate::policy(Stock::class, StockPolicy::class);
        Gate::policy(Promotion::class, PromotionPolicy::class);
        Gate::policy(SellerPayout::class, PayoutPolicy::class);
        Gate::policy(Listing::class, ListingPolicy::class);
        Gate::policy(Visit::class, VisitPolicy::class);
        Gate::policy(ListingReview::class, ListingReviewPolicy::class);
        Gate::policy(Notification::class, NotificationPolicy::class);
        Gate::policy(OwnerVerificationCase::class, OwnerVerificationCasePolicy::class);
        Gate::policy(OwnerVerificationDocument::class, OwnerVerificationDocumentPolicy::class);

        User::observe(UserObserver::class);
        OrderItem::observe(OrderItemObserver::class);
        Stock::observe(StockObserver::class);
    }
}
