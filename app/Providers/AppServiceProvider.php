<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

// Models
use App\Models\Listing;
use App\Models\Support\Notification;
use App\Models\Support\NotificationCampaign;
use App\Models\Support\SupportTicket;
use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\ListingReview;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Models\Conversation;

// Policies
use App\Policies\ListingPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\NotificationCampaignPolicy;
use App\Policies\Support\SupportTicketPolicy;
use App\Policies\VisitPolicy;
use App\Policies\VisitDisputePolicy;
use App\Policies\ListingReviewPolicy;
use App\Policies\OwnerVerificationCasePolicy;
use App\Policies\OwnerVerificationDocumentPolicy;
use App\Models\Backup;
use App\Policies\BackupPolicy;
use App\Policies\ConversationPolicy;

// Observers

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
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
            $credentialKey = hash(
                'sha256',
                $email . '|' . (string) $request->ip(),
            );

            return [
                Limit::perMinute(30)->by('auth-ip:' . $request->ip()),
                Limit::perMinute(5)->by('auth-credential:' . $credentialKey),
            ];
        });

        // ============================================
        // POLICIES
        // ============================================
        Gate::policy(Listing::class,       ListingPolicy::class);
        Gate::policy(Visit::class,         VisitPolicy::class);
        Gate::policy(VisitDispute::class,  VisitDisputePolicy::class);
        Gate::policy(ListingReview::class, ListingReviewPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(Notification::class,  NotificationPolicy::class);
        Gate::policy(NotificationCampaign::class, NotificationCampaignPolicy::class);
        Gate::policy(SupportTicket::class, SupportTicketPolicy::class);
        Gate::policy(OwnerVerificationCase::class, OwnerVerificationCasePolicy::class);
        Gate::policy(OwnerVerificationDocument::class, OwnerVerificationDocumentPolicy::class);
        Gate::policy(Backup::class, BackupPolicy::class);

    }
}
