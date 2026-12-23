<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\Profile\ProfileSummaryController;
use App\Http\Controllers\Api\About\AboutController;
use App\Http\Controllers\Api\Banner\BannerController;
//use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\Admin\AdminSettingController;
use App\Http\Controllers\Api\Admin\AdminNotificationController;
use App\Http\Controllers\Api\Admin\AdminNotificationCampaignController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\AdminAccessController;
use App\Http\Controllers\Api\Admin\AdminAuditController;
use App\Http\Controllers\Api\Admin\AdminLegalDocumentController;
use App\Http\Controllers\Api\Admin\AdminFaqController;
use App\Http\Controllers\Api\Admin\AdminFaqCategoryController;
use App\Http\Controllers\Api\Listing\PublicListingController;
use App\Http\Controllers\Api\Listing\ListingReportController;
use App\Http\Controllers\Api\Admin\AdminListingReportController;
use App\Http\Controllers\Api\Listing\ListingReviewController;
use App\Http\Controllers\Api\Listing\ListingReviewImageController;
use App\Http\Controllers\Api\Listing\PublicOwnerController;
use App\Http\Controllers\Api\Admin\AdminDashboardController;
use App\Http\Controllers\Api\Admin\AdminListingController;
use App\Http\Controllers\Api\Admin\AdminListingReviewController;
use App\Http\Controllers\Api\Admin\AdminOwnerController;
use App\Http\Controllers\Api\Admin\AdminVisitController;
use App\Http\Controllers\Api\Admin\AdminSupportController;
use App\Http\Controllers\Api\Admin\AdminPropertyReportController;
use App\Http\Controllers\Api\Admin\AdminBackupController;
use App\Http\Controllers\Api\Support\FaqController;
use App\Http\Controllers\Api\Support\FaqCategoryController;
use App\Http\Controllers\Api\Support\SupportTicketController;
use App\Http\Controllers\Api\Support\TicketMessageController;
use App\Http\Controllers\Api\Support\ContactController;
use App\Http\Controllers\Api\User\UserPreferencesController;
use App\Http\Controllers\Api\Legal\LegalDocumentController;
use App\Http\Controllers\Api\Notification\CustomerNotificationController;
use App\Http\Controllers\Api\Owner\OwnerDashboardController;
use App\Http\Controllers\Api\Owner\OwnerVerificationController;
use App\Http\Controllers\Api\Admin\AdminOwnerVerificationController;
use App\Http\Controllers\Api\Visit\VisitController;
use App\Http\Controllers\Api\Messaging\ConversationController;
use App\Http\Controllers\Api\Messaging\MessageController;
use App\Http\Controllers\Api\Messaging\ContactEmailController;




/*
|--------------------------------------------------------------------------
| API Routes - LogeFacile
|--------------------------------------------------------------------------
*/

// ============================================
// 🔓 ROUTES PUBLIQUES (SANS AUTHENTIFICATION)
// ============================================
Route::prefix('v1')->group(function () {
    Route::get('/app/about', [AboutController::class, 'show'])->middleware('throttle:60,1');

    // ============ PROPRIÉTAIRES PUBLICS ============
    Route::get('/proprietaires', [PublicOwnerController::class, 'index'])
        ->middleware('throttle:60,1');
    Route::get('/proprietaires/{owner}', [PublicOwnerController::class, 'show'])
        ->whereNumber('owner')
        ->middleware('throttle:60,1');

    // ============ MÉDIAS DES AVIS IMMOBILIERS ============
    Route::get('/listing-review-images/{image}', [ListingReviewImageController::class, 'show'])
        ->whereNumber('image')
        ->middleware('throttle:60,1')
        ->name('listing-review-images.show');

    // ============ ANNONCES IMMOBILIÈRES (PUBLIC) ============
    Route::prefix('annonces')->group(function () {
        Route::get('/suggestions', [PublicListingController::class, 'suggestions'])
            ->middleware('throttle:30,1');
        Route::get('/categories', [PublicListingController::class, 'categories'])
            ->middleware('throttle:60,1');
        Route::get('/', [PublicListingController::class, 'index'])
            ->middleware('throttle:60,1');
        Route::get('/{listing}/reviews', [ListingReviewController::class, 'index'])
            ->whereNumber('listing')
            ->middleware('throttle:60,1');
        Route::get('/{listing}', [PublicListingController::class, 'show'])
            ->middleware('throttle:60,1');
    });
    
    // ============ AUTHENTIFICATION ============
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])
            ->middleware('throttle:auth');
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:auth');
        Route::post('/google', [GoogleAuthController::class, 'login'])
            ->middleware('throttle:auth');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:auth');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:auth');
        Route::post('/refresh-token', [AuthController::class, 'refreshToken'])
            ->middleware('throttle:auth');
        Route::get('/verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->whereNumber('id')
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
    });
    
    // ============ PRODUITS (PUBLIC) ============
    
    // ============ CATÉGORIES (PUBLIC) ============
    
    // ============ MARQUES (PUBLIC) ============

    // ============ BANNIÈRES (PUBLIC) ============
    Route::prefix('banners')->group(function () {
        Route::get('/', [BannerController::class, 'index']);
        Route::get('/{id}', [BannerController::class, 'show']);
    });

    // ============ BOUTIQUES PUBLIQUES ============
    
    
});

// ============================================
// 🔒 ROUTES PROTÉGÉES (AUTHENTIFICATION REQUISE)
// ============================================
Route::prefix('v1')->middleware(['auth:sanctum', 'user.active'])->group(function () {
    // ============ MESSAGERIE PRIVÉE LOCATAIRE–PROPRIÉTAIRE ============
    Route::prefix('conversations')
        ->middleware('role:owner,tenant,client')
        ->group(function () {
            Route::get('/', [ConversationController::class, 'index']);
            Route::post('/', [ConversationController::class, 'start'])
                ->middleware('throttle:20,1');
            Route::get('/{conversation}', [ConversationController::class, 'show']);
            Route::patch('/{conversation}/archive', [ConversationController::class, 'archive']);
            Route::patch('/{conversation}/unarchive', [ConversationController::class, 'unarchive']);
            Route::patch('/{conversation}/mute', [ConversationController::class, 'mute']);
            Route::get('/{conversation}/messages/search', [MessageController::class, 'search']);
            Route::get('/{conversation}/messages', [MessageController::class, 'index']);
            Route::post('/{conversation}/messages', [MessageController::class, 'store'])
                ->middleware('throttle:30,1');
            Route::post('/{conversation}/read', [ConversationController::class, 'read']);
            Route::post('/{conversation}/email', [ContactEmailController::class, 'store'])
                ->middleware('throttle:5,1');
        });

    Route::get('/me/profile-summary', ProfileSummaryController::class)
        ->middleware('role:tenant,client,owner');
    Route::get('/me/preferences', [UserPreferencesController::class, 'show']);
    Route::put('/me/preferences', [UserPreferencesController::class, 'update']);
    Route::post('/auth/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1');
    Route::post('/proprietaire/onboarding/dismiss', [OwnerDashboardController::class, 'dismissOnboarding'])
        ->middleware('role:owner');
    Route::post('/proprietaire/onboarding/reopen', [OwnerDashboardController::class, 'reopenOnboarding'])
        ->middleware('role:owner');
    Route::get('/proprietaire/dashboard', [OwnerDashboardController::class, 'index'])
        ->middleware('role:owner');

    Route::prefix('owner/verification')
        ->middleware(['role:owner,seller', 'throttle:owner-verification-actions'])
        ->group(function () {
            Route::get('/', [OwnerVerificationController::class, 'show']);
            Route::get('/history', [OwnerVerificationController::class, 'history']);
            Route::post('/', [OwnerVerificationController::class, 'store']);
            Route::patch('/{case}', [OwnerVerificationController::class, 'update'])->whereNumber('case');
            Route::post('/{case}/documents', [OwnerVerificationController::class, 'uploadDocument'])
                ->middleware('throttle:owner-verification-upload')
                ->whereNumber('case');
            Route::delete('/{case}/documents/{document}', [OwnerVerificationController::class, 'removeDocument'])
                ->whereNumber(['case', 'document']);
            Route::post('/{case}/submit', [OwnerVerificationController::class, 'submit'])->whereNumber('case');
            Route::post('/{case}/corrections/{correction}/respond', [OwnerVerificationController::class, 'respondCorrection'])
                ->whereNumber(['case', 'correction']);
        });

    // ============ FAVORIS IMMOBILIERS (LOCATAIRE) ============
    Route::prefix('me/favoris')
        ->middleware('role:tenant,client')
        ->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\Listing\ListingFavoriteController::class, 'index']);
            Route::delete('/', [\App\Http\Controllers\Api\Listing\ListingFavoriteController::class, 'clear']);
            Route::put('/{listing}', [\App\Http\Controllers\Api\Listing\ListingFavoriteController::class, 'store']);
            Route::delete('/{listing}', [\App\Http\Controllers\Api\Listing\ListingFavoriteController::class, 'destroy']);
        });

    // ============ VISITES (LOCATAIRE) ============
    Route::prefix('me/visits')
        ->middleware('role:tenant,client')
        ->group(function () {
            Route::get('/', [VisitController::class, 'tenantIndex']);
            Route::post('/', [VisitController::class, 'store']);
            Route::get('/{visit}', [VisitController::class, 'show'])->whereNumber('visit');
            Route::post('/{visit}/confirm', [VisitController::class, 'confirm'])->whereNumber('visit');
            Route::post('/{visit}/propose-time', [VisitController::class, 'proposeTime'])->whereNumber('visit');
            Route::post('/{visit}/decline-proposal', [VisitController::class, 'declineProposal'])->whereNumber('visit');
            Route::post('/{visit}/cancel', [VisitController::class, 'cancel'])->whereNumber('visit');
        });

    // ============ CONTESTATIONS DES VISITES PAR LES PARTICIPANTS ============
    Route::post('/visits/{visit}/disputes', [\App\Http\Controllers\Api\Visit\VisitDisputeController::class, 'store'])
        ->whereNumber('visit')->middleware('throttle:5,1');
    Route::get('/visits/{visit}/disputes', [\App\Http\Controllers\Api\Visit\VisitDisputeController::class, 'forVisit'])
        ->whereNumber('visit');
    Route::get('/visit-disputes/{dispute}', [\App\Http\Controllers\Api\Visit\VisitDisputeController::class, 'participantShow'])->whereNumber('dispute');
    Route::get('/visit-disputes/{dispute}/messages', [\App\Http\Controllers\Api\Visit\VisitDisputeController::class, 'participantMessages'])->whereNumber('dispute');
    Route::post('/visit-disputes/{dispute}/evidence', [\App\Http\Controllers\Api\Visit\VisitDisputeController::class, 'evidence'])
        ->whereNumber('dispute')->middleware('throttle:5,1');
    Route::get('/visit-disputes/{dispute}/evidences/{evidence}/download', [\App\Http\Controllers\Api\Visit\VisitDisputeController::class, 'downloadEvidence'])
        ->whereNumber(['dispute', 'evidence']);
    Route::post('/visit-dispute-messages/{message}/response', [\App\Http\Controllers\Api\Visit\VisitDisputeController::class, 'respond'])
        ->whereNumber('message')->middleware('throttle:10,1');

    // ============ SIGNALEMENTS D’ANNONCES PAR LES LOCATAIRES ============
    Route::post('/me/annonces/{listing}/reports', [ListingReportController::class, 'store'])
        ->whereNumber('listing')
        ->middleware(['role:tenant', 'throttle:5,1']);

    // ============ AVIS LOCATAIRE SUR LES LOGEMENTS ============
    Route::prefix('me/annonces/{listing}/reviews')
        ->middleware('role:tenant,client')
        ->group(function () {
            Route::get('/eligibility', [ListingReviewController::class, 'eligibility']);
            Route::post('/', [ListingReviewController::class, 'store'])
                ->middleware('throttle:10,1');
        });

    // ============ SIGNALEMENTS D'AVIS IMMOBILIERS ============
    Route::post('/listing-reviews/{review}/reports', [ListingReviewController::class, 'report'])
        ->whereNumber('review')
        ->middleware(['role:tenant,client,owner', 'throttle:5,1']);

    // ============ AVIS DES LOGEMENTS DU PROPRIÉTAIRE ============
    Route::prefix('owner/reviews')
        ->middleware('role:owner')
        ->group(function () {
            Route::get('/summary', [ListingReviewController::class, 'ownerSummary']);
            Route::get('/listings', [ListingReviewController::class, 'ownerListings']);
            Route::get('/', [ListingReviewController::class, 'ownerIndex']);
            Route::get('/{review}', [ListingReviewController::class, 'ownerShow'])->whereNumber('review');
            Route::post('/{review}/reports', [ListingReviewController::class, 'report'])
                ->whereNumber('review')
                ->middleware('throttle:5,1');
            Route::post('/{review}/response', [ListingReviewController::class, 'respond'])
                ->whereNumber('review');
            Route::put('/{review}/response', [ListingReviewController::class, 'respond'])
                ->whereNumber('review');
        });

    // ============ VISITES REÇUES (PROPRIÉTAIRE) ============
    Route::prefix('owner/visits')
        ->middleware('role:owner')
        ->group(function () {
            Route::get('/', [VisitController::class, 'ownerIndex']);
            Route::get('/{visit}', [VisitController::class, 'show'])->whereNumber('visit');
            Route::post('/{visit}/accept', [VisitController::class, 'accept'])->whereNumber('visit');
            Route::post('/{visit}/reject', [VisitController::class, 'reject'])->whereNumber('visit');
            Route::post('/{visit}/confirm', [VisitController::class, 'confirm'])->whereNumber('visit');
            Route::post('/{visit}/propose-time', [VisitController::class, 'proposeTime'])->whereNumber('visit');
            Route::post('/{visit}/decline-proposal', [VisitController::class, 'declineProposal'])->whereNumber('visit');
            Route::post('/{visit}/cancel', [VisitController::class, 'cancel'])->whereNumber('visit');
            Route::post('/{visit}/complete', [VisitController::class, 'complete'])->whereNumber('visit');
            Route::post('/{visit}/no-show', [VisitController::class, 'noShow'])->whereNumber('visit');
        });

    // ============ ANNONCES IMMOBILIÈRES (PROPRIÉTAIRE) ============
    Route::prefix('owner/listings')
        ->middleware('role:owner')
        ->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\Owner\ListingController::class, 'index']);
            Route::post('/', [\App\Http\Controllers\Api\Owner\ListingController::class, 'store']);
            Route::get('/{listing}', [\App\Http\Controllers\Api\Owner\ListingController::class, 'show']);
            Route::put('/{listing}', [\App\Http\Controllers\Api\Owner\ListingController::class, 'update']);
            Route::patch('/{listing}/availability', [\App\Http\Controllers\Api\Owner\ListingController::class, 'updateAvailability']);
            Route::post('/{listing}/publish', [\App\Http\Controllers\Api\Owner\ListingController::class, 'publish']);
            Route::post('/{listing}/unpublish', [\App\Http\Controllers\Api\Owner\ListingController::class, 'unpublish']);
            Route::delete('/{listing}', [\App\Http\Controllers\Api\Owner\ListingController::class, 'destroy']);
            Route::post('/{listing}/restore', [\App\Http\Controllers\Api\Owner\ListingController::class, 'restore'])
                ->withTrashed();
            Route::post('/{listing}/photos', [\App\Http\Controllers\Api\Owner\ListingController::class, 'addPhoto']);
            Route::delete('/{listing}/photos/{image}', [\App\Http\Controllers\Api\Owner\ListingController::class, 'deleteListingPhoto'])
                ->whereNumber(['listing', 'image']);
            Route::put('/{listing}/photos/order', [\App\Http\Controllers\Api\Owner\ListingController::class, 'reorderPhotos'])
                ->whereNumber('listing');
            Route::post('/{listing}/photo', [\App\Http\Controllers\Api\Owner\ListingController::class, 'uploadPhoto']);
            Route::delete('/{listing}/photo', [\App\Http\Controllers\Api\Owner\ListingController::class, 'deletePhoto']);
        });
    
    // ============ AUTHENTIFICATION ============
    Route::prefix('auth')->group(function () {
        Route::post('/google/link', [GoogleAuthController::class, 'link'])
            ->middleware('throttle:auth');
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::post('/upload-avatar', [AuthController::class, 'uploadAvatar']);
    });
    
    // ============ AVIS IMMOBILIERS ============


    // ============ COMMANDES (CLIENT) ============

    // ============ NOTIFICATIONS CLIENT ============
    Route::prefix('notifications')->group(function () {
        Route::get('/', [CustomerNotificationController::class, 'index']);
        Route::get('/unread-count', [CustomerNotificationController::class, 'unreadCount']);
        Route::post('/mark-all-read', [CustomerNotificationController::class, 'markAllAsRead']);
        Route::post('/{id}/read', [CustomerNotificationController::class, 'markAsRead']);
        Route::post('/{id}/unread', [CustomerNotificationController::class, 'markAsUnread']);
        Route::post('/{id}/restore', [CustomerNotificationController::class, 'restore']);
        Route::delete('/', [CustomerNotificationController::class, 'clearAll']);
        Route::delete('/{id}', [CustomerNotificationController::class, 'destroy']);
    });

    Route::prefix('me/notifications')->group(function () {
        Route::get('/', [CustomerNotificationController::class, 'index']);
        Route::get('/unread-count', [CustomerNotificationController::class, 'unreadCount']);
        Route::delete('/', [CustomerNotificationController::class, 'clearAll']);
        Route::patch('/read-all', [CustomerNotificationController::class, 'markAllAsRead']);
        Route::patch('/{id}/read', [CustomerNotificationController::class, 'markAsRead']);
        Route::patch('/{id}/unread', [CustomerNotificationController::class, 'markAsUnread']);
        Route::delete('/{id}', [CustomerNotificationController::class, 'destroy']);
    });

    // ============ APPLICATION LIVREUR ============
    
});

// ============================================
// 👑 ROUTES ADMIN (RÔLE ADMIN REQUIS)
// ============================================
Route::prefix('v1/admin')->middleware(['auth:sanctum', 'user.active', 'admin.panel'])->group(function () {

    Route::prefix('backups')->group(function () {
        Route::get('/stats', [AdminBackupController::class, 'stats']);
        Route::get('/schedule', [AdminBackupController::class, 'schedule']);
        Route::put('/schedule', [AdminBackupController::class, 'updateSchedule']);
        Route::get('/', [AdminBackupController::class, 'index']);
        Route::post('/', [AdminBackupController::class, 'store'])->middleware('throttle:5,1');
        Route::get('/{backup}/download', [AdminBackupController::class, 'download'])
            ->middleware('throttle:10,1');
        Route::post('/{backup}/verify', [AdminBackupController::class, 'verify'])->middleware('throttle:5,1');
        Route::post('/{backup}/restore', [AdminBackupController::class, 'restore'])->middleware('throttle:2,1');
        Route::delete('/{backup}', [AdminBackupController::class, 'destroy'])->middleware('throttle:5,1');
        Route::get('/{backup}', [AdminBackupController::class, 'show']);
    });
    Route::get('/backup-restorations/{restoration}', [AdminBackupController::class, 'restoration']);

    Route::prefix('listing-reports')->group(function () {
        Route::get('/', [AdminListingReportController::class, 'index']);
        Route::get('/{report}', [AdminListingReportController::class, 'show'])->whereNumber('report');
        Route::post('/{report}/assign', [AdminListingReportController::class, 'assign'])->whereNumber('report');
        Route::post('/{report}/resolve', [AdminListingReportController::class, 'resolve'])->whereNumber('report');
        Route::post('/{report}/dismiss', [AdminListingReportController::class, 'dismiss'])->whereNumber('report');
    });

    Route::prefix('listing-review-reports')->group(function () {
        Route::get('/', [AdminListingReviewController::class, 'reports']);
        Route::get('/{report}', [AdminListingReviewController::class, 'reportDetail'])->whereNumber('report');
        Route::post('/{report}/resolve', [AdminListingReviewController::class, 'resolve'])->whereNumber('report');
        Route::patch('/{report}/resolve', [AdminListingReviewController::class, 'resolve'])->whereNumber('report');
    });

    Route::get('/listing-reviews', [AdminListingReviewController::class, 'index']);
    Route::get('/listing-reviews/{review}/history', [AdminListingReviewController::class, 'history'])->whereNumber('review');
    Route::get('/listing-reviews/{review}/reports', [AdminListingReviewController::class, 'reportsForReview'])->whereNumber('review');
    Route::get('/listing-reviews/{review}', [AdminListingReviewController::class, 'show'])->whereNumber('review');
    Route::patch('/listing-reviews/{review}/moderation', [AdminListingReviewController::class, 'moderate'])->whereNumber('review');

    Route::prefix('owners')->group(function () {
        Route::get('/', [AdminOwnerController::class, 'index']);
        Route::get('/{owner}', [AdminOwnerController::class, 'show'])->whereNumber('owner');
    });

    Route::prefix('visits')->group(function () {
        Route::get('/stats', [AdminVisitController::class, 'stats']);
        Route::get('/owners', [AdminVisitController::class, 'owners']);
        Route::get('/', [AdminVisitController::class, 'index']);
        Route::get('/{visit}/history', [AdminVisitController::class, 'history'])->whereNumber('visit');
        Route::get('/{visit}/disputes', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'forVisit'])->whereNumber('visit');
        Route::post('/{visit}/disputes', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'open'])->whereNumber('visit');
        Route::get('/{visit}', [AdminVisitController::class, 'show'])->whereNumber('visit');
    });

    Route::prefix('visit-disputes')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'index']);
        Route::get('/escalation-recipients', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'escalationRecipients']);
        Route::get('/{dispute}/messages', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'messages'])->whereNumber('dispute');
        Route::get('/{dispute}', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'show'])->whereNumber('dispute');
        Route::patch('/{dispute}/assignment', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'assign'])->whereNumber('dispute');
        Route::post('/{dispute}/requests', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'requestExplanation'])->whereNumber('dispute');
        Route::post('/{dispute}/requests/evidence', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'requestEvidence'])->whereNumber('dispute');
        Route::post('/{dispute}/dismiss', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'dismiss'])->whereNumber('dispute');
        Route::post('/{dispute}/resolve', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'resolve'])->whereNumber('dispute');
        Route::post('/{dispute}/escalate', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'escalate'])->whereNumber('dispute');
        Route::get('/{dispute}/evidences/{evidence}/download', [\App\Http\Controllers\Api\Admin\AdminVisitDisputeController::class, 'downloadEvidence'])->whereNumber(['dispute', 'evidence']);
    });

    Route::get('/support/agents', [AdminSupportController::class, 'agents']);

    Route::prefix('support/tickets')->group(function () {
        Route::get('/stats', [AdminSupportController::class, 'stats']);
        Route::get('/', [AdminSupportController::class, 'index']);
        Route::get('/{ticket}/attachment', [AdminSupportController::class, 'attachment'])->whereNumber('ticket');
        Route::get('/{ticket}/messages/{message}/attachment', [AdminSupportController::class, 'messageAttachment'])
            ->whereNumber(['ticket', 'message']);
        Route::post('/{ticket}/assign', [AdminSupportController::class, 'assign'])->whereNumber('ticket');
        Route::patch('/{ticket}/priority', [AdminSupportController::class, 'updatePriority'])->whereNumber('ticket');
        Route::get('/{ticket}', [AdminSupportController::class, 'show'])->whereNumber('ticket');
        Route::post('/{ticket}/messages', [AdminSupportController::class, 'reply'])->whereNumber('ticket');
        Route::patch('/{ticket}/status', [AdminSupportController::class, 'updateStatus'])->whereNumber('ticket');
    });

    Route::prefix('reports/properties')->group(function () {
        Route::get('/', [AdminPropertyReportController::class, 'index']);
        Route::get('/export', [AdminPropertyReportController::class, 'export']);
    });

    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->middleware('throttle:30,1');

    Route::prefix('owner-verifications')->group(function () {
        Route::get('/agents', [AdminOwnerVerificationController::class, 'agents']);
        Route::get('/stats', [AdminOwnerVerificationController::class, 'stats']);
        Route::get('/', [AdminOwnerVerificationController::class, 'index']);
        Route::get('/cases/{case}', [AdminOwnerVerificationController::class, 'show'])->whereNumber('case');
        Route::get('/cases/{case}/history', [AdminOwnerVerificationController::class, 'history'])->whereNumber('case');
        Route::post('/cases/{case}/assign', [AdminOwnerVerificationController::class, 'assign'])->whereNumber('case');
        Route::post('/cases/{case}/start-review', [AdminOwnerVerificationController::class, 'startReview'])->whereNumber('case');
        Route::post('/cases/{case}/request-correction', [AdminOwnerVerificationController::class, 'requestCorrection'])->whereNumber('case');
        Route::post('/cases/{case}/request-reverification', [AdminOwnerVerificationController::class, 'requestReverification'])->whereNumber('case');
        Route::patch('/cases/{case}/documents/{document}/review', [AdminOwnerVerificationController::class, 'reviewDocument'])
            ->whereNumber(['case', 'document']);
        Route::post('/cases/{case}/approve', [AdminOwnerVerificationController::class, 'approve'])->whereNumber('case');
        Route::post('/cases/{case}/reject', [AdminOwnerVerificationController::class, 'reject'])->whereNumber('case');
        Route::get('/cases/{case}/documents/{document}/download', [AdminOwnerVerificationController::class, 'downloadDocument'])
            ->whereNumber(['case', 'document']);
        Route::get('/cases/{case}/documents/{document}', [AdminOwnerVerificationController::class, 'document'])
            ->whereNumber(['case', 'document']);
    });

    Route::prefix('annonces')->group(function () {
        Route::get('/stats', [AdminListingController::class, 'stats']);
        Route::get('/', [AdminListingController::class, 'index']);
        Route::get('/{listing}/history', [AdminListingController::class, 'history'])->whereNumber('listing');
        Route::get('/{listing}/reports', [AdminListingController::class, 'reports'])->whereNumber('listing');
        Route::get('/{listing}', [AdminListingController::class, 'show'])->whereNumber('listing');
        Route::patch('/{listing}/moderation', [AdminListingController::class, 'moderate'])->whereNumber('listing');
    });

    
    // ============ GESTION DES PRODUITS ============
    
    // ============ GESTION DES CATÉGORIES ============
    
    // ============ GESTION DES MARQUES ============

// ============ UTILISATEURS ============
Route::prefix('users')->group(function () {
    Route::get('/', [AdminUserController::class, 'index']);
    Route::post('/', [AdminUserController::class, 'store']);
    Route::get('/recent', [AdminUserController::class, 'recent']);
    Route::get('/stats/count', [AdminUserController::class, 'statsCount']);
    Route::get('/stats/by-role', [AdminUserController::class, 'statsByRole']);
    Route::get('/by-email/{email}', [AdminUserController::class, 'showByEmail']);
    Route::get('/{id}', [AdminUserController::class, 'show']);
    Route::put('/{id}', [AdminUserController::class, 'update']);
    Route::delete('/{id}', [AdminUserController::class, 'destroy']);
    Route::post('/{id}/restore', [AdminUserController::class, 'restore']);
    Route::put('/{id}/role', [AdminUserController::class, 'changeRole']);
    Route::post('/{id}/activate', [AdminUserController::class, 'activate']);
    Route::post('/{id}/deactivate', [AdminUserController::class, 'deactivate']);
    Route::post('/{id}/suspend', [AdminUserController::class, 'suspend']);
    Route::post('/{id}/unsuspend', [AdminUserController::class, 'unsuspend']);
    Route::post('/{id}/ban', [AdminUserController::class, 'ban']);
    Route::post('/{id}/unban', [AdminUserController::class, 'unban']);

    // 🆕 NOUVELLES ROUTES AVATAR
    Route::post('/{id}/avatar', [AdminUserController::class, 'uploadAvatar']);
    Route::delete('/{id}/avatar', [AdminUserController::class, 'deleteAvatar']);
});

    // ============ PERMISSIONS DU PERSONNEL ADMINISTRATIF ============
    Route::prefix('access')->group(function () {
        Route::get('/permissions', [AdminAccessController::class, 'permissions']);
        Route::get('/staff-role', [AdminAccessController::class, 'staffRole']);
        Route::put('/staff-role/permissions', [AdminAccessController::class, 'updateStaffRolePermissions']);
        Route::get('/roles', [AdminAccessController::class, 'roles']);
        Route::post('/roles', [AdminAccessController::class, 'storeRole']);
        Route::put('/roles/{id}', [AdminAccessController::class, 'updateRole'])->whereNumber('id');
        Route::delete('/roles/{id}', [AdminAccessController::class, 'destroyRole'])->whereNumber('id');
        Route::get('/staff', [AdminAccessController::class, 'staff']);
        Route::put('/staff/{userId}/roles', [AdminAccessController::class, 'updateStaffRoles'])
            ->whereNumber('userId');
    });

    // ============ AUDIT ET ÉVÉNEMENTS DE SÉCURITÉ ============
    Route::prefix('audit')->group(function () {
        Route::get('/logs/export', [AdminAuditController::class, 'export']);
        Route::get('/logs', [AdminAuditController::class, 'logs']);
        Route::get('/security', [AdminAuditController::class, 'securityEvents']);
        Route::get('/technical', [AdminAuditController::class, 'technical']);
    });

    // ============ DOCUMENTS LÉGAUX ============
    Route::prefix('legal-documents')->group(function () {
        Route::get('/', [AdminLegalDocumentController::class, 'index']);
        Route::post('/', [AdminLegalDocumentController::class, 'store']);
        Route::get('/{id}/versions', [AdminLegalDocumentController::class, 'versions'])->whereNumber('id');
        Route::post('/{id}/submit-review', [AdminLegalDocumentController::class, 'submitForReview'])->whereNumber('id');
        Route::post('/{id}/approve', [AdminLegalDocumentController::class, 'approve'])->whereNumber('id');
        Route::post('/{id}/request-changes', [AdminLegalDocumentController::class, 'requestChanges'])->whereNumber('id');
        Route::get('/{id}', [AdminLegalDocumentController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [AdminLegalDocumentController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/publish', [AdminLegalDocumentController::class, 'publish'])->whereNumber('id');
        Route::post('/{id}/unpublish', [AdminLegalDocumentController::class, 'unpublish'])->whereNumber('id');
        Route::delete('/{id}', [AdminLegalDocumentController::class, 'destroy'])->whereNumber('id');
    });

    // ============ FAQ ADMINISTRATIVES ============
    Route::prefix('faqs')->group(function () {
        Route::get('/stats', [AdminFaqController::class, 'stats']);
        Route::get('/', [AdminFaqController::class, 'index']);
        Route::post('/', [AdminFaqController::class, 'store']);
        Route::put('/reorder', [AdminFaqController::class, 'reorder']);
        Route::get('/{id}', [AdminFaqController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [AdminFaqController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/publish', [AdminFaqController::class, 'publish'])->whereNumber('id');
        Route::post('/{id}/unpublish', [AdminFaqController::class, 'unpublish'])->whereNumber('id');
        Route::delete('/{id}', [AdminFaqController::class, 'destroy'])->whereNumber('id');
    });
    Route::prefix('faq-categories')->group(function () {
        Route::get('/', [AdminFaqCategoryController::class, 'index']);
        Route::post('/', [AdminFaqCategoryController::class, 'store']);
        Route::put('/reorder', [AdminFaqCategoryController::class, 'reorder']);
        Route::post('/{id}/publish', [AdminFaqCategoryController::class, 'publish'])->whereNumber('id');
        Route::post('/{id}/unpublish', [AdminFaqCategoryController::class, 'unpublish'])->whereNumber('id');
        Route::put('/{id}', [AdminFaqCategoryController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [AdminFaqCategoryController::class, 'destroy'])->whereNumber('id');
    });

    // ============ GESTION DES BANNIÈRES ============
    Route::prefix('banners')->group(function () {
        Route::get('/', [BannerController::class, 'adminIndex']);
        Route::get('/{banner}', [BannerController::class, 'adminShow']);
        Route::post('/', [BannerController::class, 'store']);
        Route::put('/{id}', [BannerController::class, 'update']);
        Route::delete('/{id}', [BannerController::class, 'destroy']);
    });

    // ============ PARAMÈTRES ============
    Route::prefix('settings')->group(function () {
        Route::get('/', [AdminSettingController::class, 'index']);
        Route::get('/grouped', [AdminSettingController::class, 'grouped']);
        Route::get('/public', [AdminSettingController::class, 'publicSettings']);
        Route::post('/logo', [AdminSettingController::class, 'uploadLogo']);
        Route::get('/check-key/{key}', [AdminSettingController::class, 'checkKey']);
        Route::get('/stats/count', [AdminSettingController::class, 'statsCount']);
        Route::get('/stats/by-group', [AdminSettingController::class, 'statsByGroup']);
        Route::get('/{key}/history', [AdminSettingController::class, 'history']);
        Route::get('/group/{group}', [AdminSettingController::class, 'byGroup']);
        Route::get('/{key}', [AdminSettingController::class, 'show']);
        Route::post('/', [AdminSettingController::class, 'store']);
        Route::put('/bulk-update', [AdminSettingController::class, 'bulkUpdate']);
        Route::put('/group/{group}', [AdminSettingController::class, 'updateGroup']);
        Route::put('/{key}', [AdminSettingController::class, 'update']);
        Route::post('/{key}/activate', [AdminSettingController::class, 'activate']);
        Route::post('/{key}/deactivate', [AdminSettingController::class, 'deactivate']);
        Route::post('/cache/refresh', [AdminSettingController::class, 'refreshCache']);
        Route::post('/cache/clear', [AdminSettingController::class, 'clearCache']);
        Route::delete('/{key}', [AdminSettingController::class, 'destroy']);
    });

    // ============ NOTIFICATIONS ============
    Route::prefix('notifications')->group(function () {
        Route::prefix('campaigns')->middleware('throttle:10,1')->group(function () {
            Route::get('/', [AdminNotificationCampaignController::class, 'index']);
            Route::post('/', [AdminNotificationCampaignController::class, 'store']);
            Route::get('/{id}', [AdminNotificationCampaignController::class, 'show'])->whereNumber('id');
            Route::put('/{id}', [AdminNotificationCampaignController::class, 'update'])->whereNumber('id');
            Route::post('/{id}/preview', [AdminNotificationCampaignController::class, 'preview'])->whereNumber('id');
            Route::post('/{id}/submit-review', [AdminNotificationCampaignController::class, 'submitReview'])->whereNumber('id');
            Route::post('/{id}/approve', [AdminNotificationCampaignController::class, 'approve'])->whereNumber('id');
            Route::post('/{id}/reject-review', [AdminNotificationCampaignController::class, 'rejectReview'])->whereNumber('id');
            Route::get('/{id}/recipients', [AdminNotificationCampaignController::class, 'recipients'])->whereNumber('id');
            Route::get('/{id}/statistics', [AdminNotificationCampaignController::class, 'statistics'])->whereNumber('id');
            Route::post('/{id}/schedule', [AdminNotificationCampaignController::class, 'schedule'])->whereNumber('id');
            Route::post('/{id}/send', [AdminNotificationCampaignController::class, 'send'])->whereNumber('id');
            Route::post('/{id}/cancel', [AdminNotificationCampaignController::class, 'cancel'])->whereNumber('id');
            Route::post('/{id}/retry', [AdminNotificationCampaignController::class, 'retry'])->whereNumber('id');
        });
        Route::get('/', [AdminNotificationController::class, 'index']);
        Route::get('/unread', [AdminNotificationController::class, 'unread']);
        Route::get('/read', [AdminNotificationController::class, 'read']);
        Route::get('/archived', [AdminNotificationController::class, 'archived']);
        Route::get('/urgent', [AdminNotificationController::class, 'urgent']);
        Route::get('/high-priority', [AdminNotificationController::class, 'highPriority']);
        Route::get('/recent', [AdminNotificationController::class, 'recent']);
        Route::get('/by-type/{type}', [AdminNotificationController::class, 'byType']);
        Route::get('/stats/count', [AdminNotificationController::class, 'statsCount']);
        Route::get('/stats/unread-count', [AdminNotificationController::class, 'statsUnreadCount']);
        Route::get('/stats/by-type', [AdminNotificationController::class, 'statsByType']);
        Route::get('/stats/by-priority', [AdminNotificationController::class, 'statsByPriority']);
        Route::get('/{id}', [AdminNotificationController::class, 'show']);
        Route::post('/{id}/read', [AdminNotificationController::class, 'markAsRead']);
        Route::post('/{id}/unread', [AdminNotificationController::class, 'markAsUnread']);
        Route::post('/{id}/archive', [AdminNotificationController::class, 'archive']);
        Route::post('/{id}/unarchive', [AdminNotificationController::class, 'unarchive']);
        Route::post('/mark-all-read', [AdminNotificationController::class, 'markAllAsRead']);
        Route::post('/archive-all-read', [AdminNotificationController::class, 'archiveAllRead']);
        Route::post('/bulk-read', [AdminNotificationController::class, 'bulkMarkAsRead']);
        Route::post('/bulk-archive', [AdminNotificationController::class, 'bulkArchive']);
        Route::post('/bulk-delete', [AdminNotificationController::class, 'bulkDelete']);
        Route::delete('/delete-all-read', [AdminNotificationController::class, 'deleteAllRead']);
        Route::delete('/delete-all-archived', [AdminNotificationController::class, 'deleteAllArchived']);
        Route::delete('/clear-all', [AdminNotificationController::class, 'clearAll']);
        Route::delete('/{id}', [AdminNotificationController::class, 'destroy']);
    });

    
    // ============ STATISTIQUES ============
    
});






/*
|--------------------------------------------------------------------------
| API Routes - Support & Légal
|--------------------------------------------------------------------------
*/

// ============================================
// FAQ (PUBLIQUES)
// ============================================
Route::prefix('faqs')->group(function () {
    Route::get('/', [FaqController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/{id}', [FaqController::class, 'show'])->whereNumber('id')->middleware('throttle:60,1');
    Route::post('/{id}/helpful', [FaqController::class, 'markHelpful'])
        ->whereNumber('id')
        ->middleware(['auth:sanctum', 'user.active', 'throttle:20,1']);
});

// ============================================
// CATÉGORIES DE FAQ (PUBLIQUES)
// ============================================
Route::prefix('faq-categories')->group(function () {
    Route::get('/', [FaqCategoryController::class, 'index']);
    Route::get('/{id}', [FaqCategoryController::class, 'show']);
});

// ============================================
// CONTACT (PUBLIQUE AVEC RATE LIMITING)
// ============================================
Route::post('/contact', [ContactController::class, 'store'])
    ->middleware(['auth:sanctum', 'user.active', 'throttle:10,1']);

// ============================================
// DOCUMENTS LÉGAUX (PUBLIQUES)
// ============================================
Route::prefix('legal/documents')->group(function () {
    Route::get('/', [LegalDocumentController::class, 'index']);
    Route::get('/type/{type}', [LegalDocumentController::class, 'showByType']);
    Route::get('/{slug}', [LegalDocumentController::class, 'show']);
});

// Compatibilité avec les anciennes applications mobiles utilisant "document".
Route::prefix('legal/document')->group(function () {
    Route::get('/', [LegalDocumentController::class, 'index']);
    Route::get('/type/{type}', [LegalDocumentController::class, 'showByType']);
    Route::get('/{slug}', [LegalDocumentController::class, 'show']);
});

// ============================================
// TICKETS DE SUPPORT (AUTHENTIFIÉES)
// ============================================
Route::middleware(['auth:sanctum', 'user.active'])->group(function () {
    Route::post('/legal/documents/{id}/accept', [LegalDocumentController::class, 'accept'])
        ->whereNumber('id')
        ->middleware('throttle:20,1');

    Route::prefix('support/tickets')->group(function () {
        Route::get('/', [SupportTicketController::class, 'index']);
        Route::post('/', [SupportTicketController::class, 'store']);
        Route::get('/{id}', [SupportTicketController::class, 'show']);
        Route::post('/{id}/close', [SupportTicketController::class, 'close']);
        Route::get('/{id}/attachment', [SupportTicketController::class, 'attachment']);
    });

    // Messages des tickets
    Route::prefix('support/tickets/{ticketId}/messages')->group(function () {
        Route::get('/', [TicketMessageController::class, 'index']);
        Route::post('/', [TicketMessageController::class, 'store']);
        Route::get('/{messageId}/attachment', [TicketMessageController::class, 'attachment'])
            ->whereNumber(['ticketId', 'messageId']);
    });
});

// Versioned compatibility routes used by the mobile application.
Route::prefix('v1')->group(function () {
    Route::prefix('faqs')->group(function () {
        Route::get('/', [FaqController::class, 'index'])->middleware('throttle:60,1');
        Route::get('/{id}', [FaqController::class, 'show'])->whereNumber('id')->middleware('throttle:60,1');
        Route::post('/{id}/helpful', [FaqController::class, 'markHelpful'])
            ->whereNumber('id')
            ->middleware(['auth:sanctum', 'user.active', 'throttle:20,1']);
    });

    Route::prefix('faq-categories')->group(function () {
        Route::get('/', [FaqCategoryController::class, 'index']);
        Route::get('/{id}', [FaqCategoryController::class, 'show'])->whereNumber('id');
    });

    Route::post('/contact', [ContactController::class, 'store'])
        ->middleware(['auth:sanctum', 'user.active', 'throttle:10,1']);

    Route::prefix('legal/documents')->group(function () {
        Route::get('/', [LegalDocumentController::class, 'index']);
        Route::get('/type/{type}', [LegalDocumentController::class, 'showByType']);
        Route::get('/{slug}', [LegalDocumentController::class, 'show']);
    });

    Route::prefix('legal/document')->group(function () {
        Route::get('/', [LegalDocumentController::class, 'index']);
        Route::get('/type/{type}', [LegalDocumentController::class, 'showByType']);
        Route::get('/{slug}', [LegalDocumentController::class, 'show']);
    });

    Route::middleware(['auth:sanctum', 'user.active'])->group(function () {
        Route::post('/legal/documents/{id}/accept', [LegalDocumentController::class, 'accept'])
            ->whereNumber('id')
            ->middleware('throttle:20,1');

        Route::prefix('support/tickets')->group(function () {
            Route::get('/', [SupportTicketController::class, 'index']);
            Route::post('/', [SupportTicketController::class, 'store']);
            Route::get('/{id}', [SupportTicketController::class, 'show'])->whereNumber('id');
            Route::post('/{id}/close', [SupportTicketController::class, 'close'])->whereNumber('id');
            Route::get('/{id}/attachment', [SupportTicketController::class, 'attachment'])->whereNumber('id');
        });

        Route::prefix('support/tickets/{ticketId}/messages')->group(function () {
            Route::get('/', [TicketMessageController::class, 'index'])->whereNumber('ticketId');
            Route::post('/', [TicketMessageController::class, 'store'])->whereNumber('ticketId');
            Route::get('/{messageId}/attachment', [TicketMessageController::class, 'attachment'])
                ->whereNumber(['ticketId', 'messageId']);
        });
    });
});
