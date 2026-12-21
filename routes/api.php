<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Profile\ProfileSummaryController;
use App\Http\Controllers\Api\About\AboutController;
use App\Http\Controllers\Api\Product\ProductController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\Banner\BannerController;
//use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\Dashboard\DashboardController;
use App\Http\Controllers\Api\Admin\AdminOrderController;
use App\Http\Controllers\Api\Admin\AdminShipmentDriverController;
use App\Http\Controllers\Api\Admin\AdminReviewController;
use App\Http\Controllers\Api\Admin\AdminStockController;
use App\Http\Controllers\Api\Admin\AdminPromotionController;
use App\Http\Controllers\Api\Admin\AdminSettingController;
use App\Http\Controllers\Api\Admin\AdminNotificationController;
use App\Http\Controllers\Api\Admin\AdminNotificationCampaignController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\AdminSellerController;
use App\Http\Controllers\Api\Admin\AdminKycController;
use App\Http\Controllers\Api\Admin\AdminAccessController;
use App\Http\Controllers\Api\Admin\AdminAuditController;
use App\Http\Controllers\Api\Admin\AdminLegalDocumentController;
use App\Http\Controllers\Api\Admin\AdminFaqController;
use App\Http\Controllers\Api\Admin\AdminFaqCategoryController;
use App\Http\Controllers\Api\Admin\AdminCatalogController;
use App\Http\Controllers\Api\Admin\AdminProductController;
use App\Http\Controllers\Api\Admin\AdminReportController;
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
use App\Http\Controllers\Api\Support\FaqController;
use App\Http\Controllers\Api\Support\FaqCategoryController;
use App\Http\Controllers\Api\Support\SupportTicketController;
use App\Http\Controllers\Api\Support\TicketMessageController;
use App\Http\Controllers\Api\Support\ContactController;
use App\Http\Controllers\Api\User\UserPreferencesController;
use App\Http\Controllers\Api\Legal\LegalDocumentController;
use App\Http\Controllers\Api\Review\ReviewController;
use App\Http\Controllers\Api\Order\OrderController;
use App\Http\Controllers\Api\Order\CustomerShipmentGpsController;
use App\Http\Controllers\Api\Notification\CustomerNotificationController;
use App\Http\Controllers\Api\Address\AddressController;
use App\Http\Controllers\Api\Store\StoreController;
use App\Http\Controllers\Api\Driver\DriverShipmentLocationController;
use App\Http\Controllers\Api\Owner\OwnerDashboardController;
use App\Http\Controllers\Api\Owner\OwnerVerificationController;
use App\Http\Controllers\Api\Admin\AdminOwnerVerificationController;
use App\Http\Controllers\Api\Visit\VisitController;
use App\Http\Controllers\Api\Messaging\ConversationController;
use App\Http\Controllers\Api\Messaging\MessageController;
use App\Http\Controllers\Api\Messaging\ContactEmailController;




/*
|--------------------------------------------------------------------------
| API Routes - ShopPro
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
if (config('legacy.commerce_enabled', false)) {
            Route::post('/register/seller', [AuthController::class, 'registerSeller'])
                ->middleware(['throttle:5,1', 'throttle:auth']);
}
        Route::post('/login', [AuthController::class, 'login'])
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
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('products')->group(function () {
            Route::get('/', [ProductController::class, 'index']);
            Route::get('/featured', [ProductController::class, 'featured']);
            Route::get('/popular', [ProductController::class, 'popular']);
            Route::get('/recent', [ProductController::class, 'recent']);
            Route::get('/on-sale', [ProductController::class, 'onSale']);
            Route::get('/search', [ProductController::class, 'search']);
            Route::get('/filter', [ProductController::class, 'filter']);
            Route::get('/category/{categoryId}', [ProductController::class, 'byCategory']);
            Route::get('/brand/{brandId}', [ProductController::class, 'byBrand']);
            Route::get('/{id}/similar', [ProductController::class, 'similar']);
            Route::get('/{id}/reviews', [ReviewController::class, 'index']);
            Route::get('/{id}', [ProductController::class, 'show']);
        });
    }
    
    // ============ CATÉGORIES (PUBLIC) ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('categories')->group(function () {
            Route::get('/', [CategoryController::class, 'index']);
            Route::get('/{id}/products', [CategoryController::class, 'products']);
            Route::get('/{id}/subcategories', [CategoryController::class, 'subcategories']);
            Route::get('/{id}', [CategoryController::class, 'show']);
        });
    }
    
    // ============ MARQUES (PUBLIC) ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('brands')->group(function () {
            Route::get('/', [BrandController::class, 'index']);
            Route::get('/{id}/products', [BrandController::class, 'products']);
            Route::get('/{id}', [BrandController::class, 'show']);
        });
    }

    // ============ BANNIÈRES (PUBLIC) ============
    Route::prefix('banners')->group(function () {
        Route::get('/', [BannerController::class, 'index']);
        Route::get('/{id}', [BannerController::class, 'show']);
    });

    // ============ BOUTIQUES PUBLIQUES ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('stores')->group(function () {
            Route::get('/', [StoreController::class, 'index']);
            Route::get('/{slug}/products', [StoreController::class, 'products']);
            Route::get('/{slug}', [StoreController::class, 'show']);
        });
    }
    
    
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
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::post('/upload-avatar', [AuthController::class, 'uploadAvatar']);
    });
    
    // ============ FAVORIS (CLIENT) ============
    // Route::prefix('favorites')->group(function () {
    //     Route::get('/', [FavoriteController::class, 'index']);
    //     Route::post('/toggle/{productId}', [FavoriteController::class, 'toggle']);
    //     Route::delete('/{id}', [FavoriteController::class, 'remove']);
    // });
    
    // ============ AVIS (CLIENT) ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('reviews')->group(function () {
            Route::post('/', [ReviewController::class, 'store']);
            Route::put('/{id}', [ReviewController::class, 'update']);
            Route::delete('/{id}', [ReviewController::class, 'destroy']);
            Route::post('/{id}/vote', [ReviewController::class, 'vote']); // 👈 NOUVEAU
        });
    }

    Route::prefix('addresses')->group(function () {
        Route::get('/', [AddressController::class, 'index']);
        Route::post('/', [AddressController::class, 'store']);
        Route::get('/{id}', [AddressController::class, 'show']);
        Route::put('/{id}', [AddressController::class, 'update']);
        Route::delete('/{id}', [AddressController::class, 'destroy']);
        Route::post('/{id}/set-default', [AddressController::class, 'setDefault']);
    });

    // ============ COMMANDES (CLIENT) ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('orders')->group(function () {
            // ============================================
            // LISTE ET CRÉATION
            // ============================================
            Route::get('/', [OrderController::class, 'index']);
            Route::post('/quote', [OrderController::class, 'quote']);
            Route::post('/', [OrderController::class, 'store']);

            // ============================================
            // DÉTAILS
            // ============================================
            Route::get('/{id}', [OrderController::class, 'show']);

            // ============================================
            // ACTIONS
            // ============================================
            Route::post('/{id}/cancel', [OrderController::class, 'cancel']);
            Route::post('/{id}/items/{itemId}/cancel', [OrderController::class, 'cancelItem']);
            Route::post('/{id}/items/{itemId}/returns', [
                \App\Http\Controllers\Api\Order\OrderItemReturnController::class,
                'store',
            ]);
            Route::get('/{id}/track', [OrderController::class, 'track']);
            Route::get('/{id}/shipments/{shipmentId}/gps', [
                CustomerShipmentGpsController::class,
                'show',
            ])->whereNumber(['id', 'shipmentId']);



            // ============================================
            // 🆕 FACTURE PDF
            // ============================================
            Route::get('/{id}/invoice', [OrderController::class, 'invoice']);
            Route::get('/by-number/{orderNumber}/invoice', [OrderController::class, 'invoiceByNumber']);
        });
    }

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
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('driver')
            ->middleware('role:delivery_driver')
            ->group(function () {
                Route::get('/shipments', [
                    DriverShipmentLocationController::class,
                    'index',
                ])->middleware('throttle:60,1');
                Route::post('/shipments/{shipmentId}/start-delivery', [
                    DriverShipmentLocationController::class,
                    'startDelivery',
                ])->whereNumber('shipmentId')->middleware('throttle:30,1');
                Route::post('/shipments/{shipmentId}/location', [
                    DriverShipmentLocationController::class,
                    'store',
                ])->whereNumber('shipmentId')->middleware('throttle:30,1');
                Route::post('/shipments/{shipmentId}/stop-sharing', [
                    DriverShipmentLocationController::class,
                    'stopSharing',
                ])->whereNumber('shipmentId')->middleware('throttle:30,1');
            });
    }
    
});

// ============================================
// 👑 ROUTES ADMIN (RÔLE ADMIN REQUIS)
// ============================================
Route::prefix('v1/admin')->middleware(['auth:sanctum', 'user.active', 'admin.panel'])->group(function () {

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

if (config('legacy.commerce_enabled', false)) {
        Route::put('/shipments/{shipmentId}/driver', [
            AdminShipmentDriverController::class,
            'assign',
        ])->whereNumber('shipmentId');
}
    
    // ============ GESTION DES PRODUITS ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('products')->group(function () {
            Route::get('/', [AdminProductController::class, 'index']);
            Route::get('/stats', [AdminProductController::class, 'stats']);
            Route::get('/owners', [AdminProductController::class, 'owners']);
            Route::get('/{id}/history', [AdminProductController::class, 'history'])->whereNumber('id');
            Route::get('/{id}', [AdminProductController::class, 'show'])->whereNumber('id');
            Route::post('/', [AdminProductController::class, 'store']);
            Route::put('/{id}', [AdminProductController::class, 'update'])->whereNumber('id');
            Route::delete('/{id}', [AdminProductController::class, 'destroy'])->whereNumber('id');
            Route::post('/{id}/restore', [AdminProductController::class, 'restore'])->whereNumber('id');
            Route::post('/{id}/images', [ProductController::class, 'uploadImages']);
            Route::delete('/{id}/images/{imageId}', [ProductController::class, 'deleteImage']);
        });
    }
    
    // ============ GESTION DES CATÉGORIES ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('categories')->group(function () {
            Route::get('/', [AdminCatalogController::class, 'categories']);
            Route::post('/', [AdminCatalogController::class, 'storeCategory']);
            Route::put('/{id}', [AdminCatalogController::class, 'updateCategory'])->whereNumber('id');
            Route::delete('/{id}', [AdminCatalogController::class, 'destroyCategory'])->whereNumber('id');
        });
    }
    
    // ============ GESTION DES MARQUES ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('brands')->group(function () {
            Route::get('/', [AdminCatalogController::class, 'brands']);
            Route::post('/', [AdminCatalogController::class, 'storeBrand']);
            Route::put('/{id}', [AdminCatalogController::class, 'updateBrand'])->whereNumber('id');
            Route::delete('/{id}', [AdminCatalogController::class, 'destroyBrand'])->whereNumber('id');
        });
    }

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

    // ============ VENDEURS ET BOUTIQUES ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('sellers')->group(function () {
            Route::get('/stats', [AdminSellerController::class, 'stats']);
            Route::get('/', [AdminSellerController::class, 'index']);
            Route::get('/{id}/history', [AdminSellerController::class, 'history'])->whereNumber('id');
            Route::get('/{id}', [AdminSellerController::class, 'show'])->whereNumber('id');
            Route::put('/{id}', [AdminSellerController::class, 'update'])->whereNumber('id');
            Route::patch('/{id}', [AdminSellerController::class, 'update'])->whereNumber('id');
            Route::post('/{id}/activate', [AdminSellerController::class, 'activate'])->whereNumber('id');
            Route::post('/{id}/deactivate', [AdminSellerController::class, 'deactivate'])->whereNumber('id');
            Route::post('/{id}/suspend', [AdminSellerController::class, 'suspend'])->whereNumber('id');
            Route::post('/{id}/unsuspend', [AdminSellerController::class, 'unsuspend'])->whereNumber('id');
            Route::patch('/{id}/feature', [AdminSellerController::class, 'feature'])->whereNumber('id');
        });
    }

    // ============ DOSSIERS KYC ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('kyc')->group(function () {
            Route::get('/stats', [AdminKycController::class, 'stats']);
            Route::get('/', [AdminKycController::class, 'index']);
            Route::get('/{id}/history', [AdminKycController::class, 'history'])->whereNumber('id');
            Route::get('/{id}/identity-number', [AdminKycController::class, 'identityNumber'])->whereNumber('id');
            Route::get('/{id}/documents/{documentId}', [AdminKycController::class, 'document'])
                ->whereNumber(['id', 'documentId']);
            Route::get('/{id}', [AdminKycController::class, 'show'])->whereNumber('id');
            Route::post('/{id}/claim', [AdminKycController::class, 'claim'])->whereNumber('id');
            Route::post('/{id}/request-correction', [AdminKycController::class, 'requestCorrection'])->whereNumber('id');
            Route::post('/{id}/approve', [AdminKycController::class, 'approve'])->whereNumber('id');
            Route::post('/{id}/reject', [AdminKycController::class, 'reject'])->whereNumber('id');
        });
    }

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

    // ============ DASHBOARD ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('reports')->group(function () {
            Route::get('/sellers', [AdminReportController::class, 'sellers']);
            Route::get('/products', [AdminReportController::class, 'products']);
            Route::get('/customers', [AdminReportController::class, 'customers']);
            Route::get('/operations', [AdminReportController::class, 'operations']);
        });
    }

    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('dashboard')->group(function () {
            Route::get('/stats', [DashboardController::class, 'stats']);
            Route::get('/stats/period', [DashboardController::class, 'statsByPeriod']);
            Route::get('/sales-by-day', [DashboardController::class, 'salesByDay']);
            Route::get('/revenue-by-month', [DashboardController::class, 'revenueByMonth']);
            Route::get('/orders-by-status', [DashboardController::class, 'ordersByStatus']);
            Route::get('/orders-by-hour', [DashboardController::class, 'ordersByHour']);
            Route::get('/orders-by-day-of-week', [DashboardController::class, 'ordersByDayOfWeek']);
            Route::get('/top-products', [DashboardController::class, 'topProducts']);
            Route::get('/top-categories', [DashboardController::class, 'topCategories']);
            Route::get('/top-brands', [DashboardController::class, 'topBrands']);
            Route::get('/recent-orders', [DashboardController::class, 'recentOrders']);
            Route::get('/recent-users', [DashboardController::class, 'recentUsers']);
            Route::get('/low-stock-products', [DashboardController::class, 'lowStockProducts']);
            Route::get('/pending-reviews-count', [DashboardController::class, 'pendingReviewsCount']);
            Route::get('/pending-orders-count', [DashboardController::class, 'pendingOrdersCount']);
            Route::get('/pending-payments-count', [DashboardController::class, 'pendingPaymentsCount']);
            Route::get('/pending-returns-count', [DashboardController::class, 'pendingReturnsCount']);
            Route::get('/sales-report', [DashboardController::class, 'salesReport']);
            Route::get('/performance', [DashboardController::class, 'performance']);
        });
    }

    // ============ COMMANDES (ADMIN) ============
    if (config('legacy.commerce_enabled', false)) {
    Route::prefix('orders')->group(function () {
        // ============================================
        // LISTE ET FILTRES
        // ============================================
        Route::get('/', [AdminOrderController::class, 'index']);
        Route::get('/sellers', [AdminOrderController::class, 'sellers']);
        Route::get('/pending', [AdminOrderController::class, 'pending']);
        Route::get('/confirmed', [AdminOrderController::class, 'confirmed']);
        Route::get('/processing', [AdminOrderController::class, 'processing']);
        Route::get('/shipped', [AdminOrderController::class, 'shipped']);
        Route::get('/delivered', [AdminOrderController::class, 'delivered']);
        Route::get('/cancelled', [AdminOrderController::class, 'cancelled']);

        // ============================================
        // RECHERCHE ET FILTRES SPÉCIAUX
        // ============================================
        Route::get('/by-user/{userId}', [AdminOrderController::class, 'byUser']);
        Route::get('/by-number/{orderNumber}', [AdminOrderController::class, 'showByNumber']);

        // ============================================
        // STATISTIQUES
        // ============================================
        Route::get('/stats/count', [AdminOrderController::class, 'statsCount']);
        Route::get('/stats/by-status', [AdminOrderController::class, 'statsByStatus']);
        Route::get('/stats/total-revenue', [AdminOrderController::class, 'statsTotalRevenue']);

        // ============================================
        // SOUS-RESSOURCES D'UNE COMMANDE
        // ============================================
        Route::get('/{id}/history', [AdminOrderController::class, 'history']);
        Route::get('/{id}/tracking', [AdminOrderController::class, 'tracking']);
        Route::get('/{id}/notes', [AdminOrderController::class, 'notes']);

        // 🆕 FACTURE PDF
        Route::get('/{id}/invoice', [AdminOrderController::class, 'invoice']);
        
        // ============================================
        // DÉTAILS
        // ============================================
        Route::get('/{id}', [AdminOrderController::class, 'show']);

        // ============================================
        // ACTIONS SUR LE STATUT
        // ============================================
        Route::post('/{id}/confirm', [AdminOrderController::class, 'confirm']);
        Route::post('/{id}/process', [AdminOrderController::class, 'process']);
        Route::post('/{id}/ship', [AdminOrderController::class, 'ship']);
        Route::post('/{id}/shipments/{shipmentId}/deliver', [AdminOrderController::class, 'deliverShipment']);
        Route::post('/{id}/deliver', [AdminOrderController::class, 'deliver']);
        Route::post('/{id}/cancel', [AdminOrderController::class, 'cancel']);
        Route::post('/{id}/refund', [AdminOrderController::class, 'refund']);
        Route::post('/{id}/return', [AdminOrderController::class, 'returnOrder']);
        Route::post('/{id}/returns/{returnId}/review', [
            \App\Http\Controllers\Api\Order\OrderItemReturnController::class,
            'reviewByAdmin',
        ]);

        // ============================================
        // ACTIONS SUR LE PAIEMENT
        // ============================================
        Route::post('/{id}/payment/paid', [AdminOrderController::class, 'markPaymentAsPaid']);
        Route::post('/{id}/payment/failed', [AdminOrderController::class, 'markPaymentAsFailed']);
        Route::post('/{id}/payment/refunded', [AdminOrderController::class, 'markPaymentAsRefunded']);

        // ============================================
        // NOTES ADMIN
        // ============================================
        Route::post('/{id}/notes', [AdminOrderController::class, 'addNote']);

        // ============================================
        // SOFT DELETE
        // ============================================
        Route::post('/{id}/restore', [AdminOrderController::class, 'restore']);
        Route::delete('/{id}', [AdminOrderController::class, 'destroy']);
    });
    }

    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('reviews')->group(function () {
            Route::get('/', [AdminReviewController::class, 'index']);
            Route::get('/pending', [AdminReviewController::class, 'pending']);
            Route::get('/approved', [AdminReviewController::class, 'approved']);
            Route::get('/rejected', [AdminReviewController::class, 'rejected']);
            Route::get('/spam', [AdminReviewController::class, 'spam']);
            Route::get('/by-product/{productId}', [AdminReviewController::class, 'byProduct']);
            Route::get('/by-user/{userId}', [AdminReviewController::class, 'byUser']);
            Route::get('/stats/count', [AdminReviewController::class, 'statsCount']);
            Route::get('/stats/by-status', [AdminReviewController::class, 'statsByStatus']);
            Route::get('/stats/by-rating', [AdminReviewController::class, 'statsByRating']);
            Route::get('/stats/by-product', [AdminReviewController::class, 'statsByProduct']); // 🆕
            Route::get('/stats/average-rating', [AdminReviewController::class, 'statsAverageRating']);

            Route::get('/{id}', [AdminReviewController::class, 'show']);
            Route::delete('/{id}', [AdminReviewController::class, 'destroy']);

            Route::post('/{id}/approve', [AdminReviewController::class, 'approve']);
            Route::post('/{id}/reject', [AdminReviewController::class, 'reject']);
            Route::post('/{id}/mark-spam', [AdminReviewController::class, 'markAsSpam']);
            Route::post('/{id}/reset', [AdminReviewController::class, 'reset']);
            Route::post('/{id}/respond', [AdminReviewController::class, 'respond']);
            Route::put('/{id}/respond', [AdminReviewController::class, 'updateResponse']);
            Route::delete('/{id}/respond', [AdminReviewController::class, 'deleteResponse']);
            Route::post('/{id}/recommend', [AdminReviewController::class, 'recommend']);
            Route::delete('/{id}/recommend', [AdminReviewController::class, 'unrecommend']);
            Route::post('/{id}/restore', [AdminReviewController::class, 'restore']);

            Route::post('/bulk-approve', [AdminReviewController::class, 'bulkApprove']);
            Route::post('/bulk-reject', [AdminReviewController::class, 'bulkReject']);
            Route::post('/bulk-delete', [AdminReviewController::class, 'bulkDelete']);
        });
    }

    // ============ STOCKS ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('stocks')->group(function () {
            Route::get('/', [AdminStockController::class, 'index']);
            Route::get('/low', [AdminStockController::class, 'lowStock']);
            Route::get('/out', [AdminStockController::class, 'outOfStock']);
            Route::get('/movements', [AdminStockController::class, 'movements']);
            Route::get('/stats', [AdminStockController::class, 'stats']);
            Route::get('/warehouses', [AdminStockController::class, 'warehouses']);
            Route::post('/', [AdminStockController::class, 'store']);
            Route::get('/{id}', [AdminStockController::class, 'show']);
            Route::post('/{id}/reserve', [AdminStockController::class, 'reserve']);
            Route::post('/{id}/release', [AdminStockController::class, 'release']);
            Route::post('/{id}/adjust', [AdminStockController::class, 'adjust']);
        });
    }

    // ============ PROMOTIONS ============
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('promotions')->group(function () {
            Route::get('/', [AdminPromotionController::class, 'index']);
            Route::get('/active', [AdminPromotionController::class, 'active']);
            Route::get('/upcoming', [AdminPromotionController::class, 'upcoming']);
            Route::get('/expired', [AdminPromotionController::class, 'expired']);
            Route::get('/featured', [AdminPromotionController::class, 'featured']);
            Route::get('/expiring-soon', [AdminPromotionController::class, 'expiringSoon']);
            Route::get('/check-slug/{slug}', [AdminPromotionController::class, 'checkSlug']);
            Route::get('/stats/count', [AdminPromotionController::class, 'statsCount']);
            Route::get('/stats/by-status', [AdminPromotionController::class, 'statsByStatus']);
            Route::get('/by-slug/{slug}', [AdminPromotionController::class, 'showBySlug']);
            Route::get('/{id}/stats', [AdminPromotionController::class, 'promotionStats']);
            Route::get('/{id}', [AdminPromotionController::class, 'show']);
            Route::post('/', [AdminPromotionController::class, 'store']);
            Route::put('/{id}', [AdminPromotionController::class, 'update']);
            Route::post('/{id}/activate', [AdminPromotionController::class, 'activate']);
            Route::post('/{id}/deactivate', [AdminPromotionController::class, 'deactivate']);
            Route::post('/{id}/pause', [AdminPromotionController::class, 'pause']);
            Route::post('/{id}/resume', [AdminPromotionController::class, 'resume']);
            Route::post('/{id}/cancel', [AdminPromotionController::class, 'cancel']);
            Route::post('/{id}/feature', [AdminPromotionController::class, 'toggleFeatured']);
            Route::post('/{id}/restore', [AdminPromotionController::class, 'restore']);
            Route::delete('/{id}', [AdminPromotionController::class, 'destroy']);
        });
    }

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
    if (config('legacy.commerce_enabled', false)) {
        Route::prefix('stats')->group(function () {
            Route::get('/products', [ProductController::class, 'stats']);
            Route::get('/categories', [CategoryController::class, 'stats']);
            Route::get('/brands', [BrandController::class, 'stats']);
        });
    }
    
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




// ============================================
// 🏪 PROFIL BOUTIQUE VENDEUR (KYC INDÉPENDANT)
// ============================================
// ⚠️ Ce groupe est séparé du reste du module seller pour
//    permettre à un vendeur KYC pending/rejected de :
//    - Voir son profil
//    - Modifier son profil
//    - Uploader logo/bannière
//    - Soumettre son KYC
//
// Middlewares :
//   - auth:sanctum       → authentification obligatoire
//   - role:seller,admin  → rôle vendeur ou admin
//   - PAS de seller.active → un vendeur pending doit pouvoir soumettre son KYC
// ============================================
if (config('legacy.commerce_enabled', false)) {
    Route::prefix('v1/seller/profile')
        ->middleware(['auth:sanctum', 'user.active', 'role:seller,admin'])
        ->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\Seller\SellerProfileController::class, 'show']);
            Route::put('/', [\App\Http\Controllers\Api\Seller\SellerProfileController::class, 'update']);
            Route::post('/logo', [\App\Http\Controllers\Api\Seller\SellerProfileController::class, 'uploadLogo']);
            Route::post('/banner', [\App\Http\Controllers\Api\Seller\SellerProfileController::class, 'uploadBanner']);
            Route::post('/submit-kyc', [\App\Http\Controllers\Api\Seller\SellerProfileController::class, 'submitKyc']);
            Route::get('/kyc', [\App\Http\Controllers\Api\Seller\SellerProfileController::class, 'kycStatus']);
        });
}

if (config('legacy.commerce_enabled', false)) {
    Route::prefix('v1/seller/dashboard')
        ->middleware(['auth:sanctum', 'user.active', 'role:seller,admin', 'seller.active:false'])
        ->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\Seller\SellerDashboardController::class, 'index']);
            Route::get('/sales-chart', [\App\Http\Controllers\Api\Seller\SellerDashboardController::class, 'salesChart']);
            Route::get('/recent-orders', [\App\Http\Controllers\Api\Seller\SellerDashboardController::class, 'recentOrders']);
            Route::get('/top-products', [\App\Http\Controllers\Api\Seller\SellerDashboardController::class, 'topProducts']);
            Route::get('/alerts', [\App\Http\Controllers\Api\Seller\SellerDashboardController::class, 'alerts']);
        });
}

// ============================================
// 🏪 ROUTES VENDEUR (RÔLE VENDEUR OU ADMIN)
// ============================================
// Sécurité :
//   1. auth:sanctum        → authentification
//   2. role:seller,admin   → rôle obligatoire
//   3. seller.active       → KYC vérifié + compte actif
// ============================================
if (config('legacy.commerce_enabled', false)) {
    Route::prefix('v1/seller')
        ->middleware(['auth:sanctum', 'user.active', 'role:seller,admin', 'seller.active'])
        ->group(function () {
            // ============================================
            // 📦 PRODUITS VENDEUR
            // ============================================
            Route::prefix('products')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'index']);
                Route::post('/', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'store']);
                Route::get('/{product}', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'show'])
                    ->middleware('ownership:product');
                Route::put('/{product}', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'update'])
                    ->middleware('ownership:product');
                Route::delete('/{product}', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'destroy'])
                    ->middleware('ownership:product');
                Route::post('/{product}/publish', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'publish'])
                    ->middleware('ownership:product');
                Route::post('/{product}/unpublish', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'unpublish'])
                    ->middleware('ownership:product');
                Route::post('/{product}/duplicate', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'duplicate'])
                    ->middleware('ownership:product');
                Route::get('/{product}/preview', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'preview'])
                    ->middleware('ownership:product');
                Route::post('/{product}/images', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'uploadImages'])
                    ->middleware('ownership:product');
                Route::delete('/{product}/images/{image}', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'deleteImage'])
                    ->middleware('ownership:product');
                Route::post('/{product}/images/reorder', [\App\Http\Controllers\Api\Seller\SellerProductController::class, 'reorderImages'])
                    ->middleware('ownership:product');
                Route::post('/dismiss-onboarding', [
                    \App\Http\Controllers\Api\Seller\SellerProfileController::class,
                    'dismissOnboarding',
                ]);
            });

            // ============================================
            // 🛒 COMMANDES VENDEUR
            // ============================================
            Route::prefix('orders')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Seller\SellerOrderController::class, 'index']);
                Route::get('/{order}', [\App\Http\Controllers\Api\Seller\SellerOrderController::class, 'show'])
                    ->middleware('ownership:order');
                Route::post('/{order}/accept', [\App\Http\Controllers\Api\Seller\SellerOrderController::class, 'accept'])
                    ->middleware('ownership:order');
                Route::post('/{order}/prepare', [\App\Http\Controllers\Api\Seller\SellerOrderController::class, 'prepare'])
                    ->middleware('ownership:order');
                Route::post('/{order}/ship', [\App\Http\Controllers\Api\Seller\SellerOrderController::class, 'ship'])
                    ->middleware('ownership:order');
                Route::post('/{order}/cancel', [\App\Http\Controllers\Api\Seller\SellerOrderController::class, 'cancel'])
                    ->middleware('ownership:order');
                Route::post('/{order}/returns/{returnId}/review', [
                    \App\Http\Controllers\Api\Order\OrderItemReturnController::class,
                    'reviewBySeller',
                ])->middleware('ownership:order');
            });

            // ============================================
            // ⭐ AVIS VENDEUR
            // ============================================
            Route::prefix('reviews')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Seller\SellerReviewController::class, 'index']);
                Route::get('/{id}', [\App\Http\Controllers\Api\Seller\SellerReviewController::class, 'show'])
                    ->middleware('ownership:review');
                Route::post('/{id}/respond', [\App\Http\Controllers\Api\Seller\SellerReviewController::class, 'respond'])
                    ->middleware('ownership:review');
                Route::put('/{id}/respond', [\App\Http\Controllers\Api\Seller\SellerReviewController::class, 'updateResponse'])
                    ->middleware('ownership:review');
                Route::delete('/{id}/respond', [\App\Http\Controllers\Api\Seller\SellerReviewController::class, 'deleteResponse'])
                    ->middleware('ownership:review');
            });

            // ============================================
            // 📦 STOCKS VENDEUR
            // ============================================
            Route::prefix('stocks')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Seller\SellerStockController::class, 'index']);
                Route::get('/low', [\App\Http\Controllers\Api\Seller\SellerStockController::class, 'lowStock']);
                Route::get('/out', [\App\Http\Controllers\Api\Seller\SellerStockController::class, 'outOfStock']);
                Route::get('/movements', [\App\Http\Controllers\Api\Seller\SellerStockController::class, 'movements']);
                Route::get('/{id}', [\App\Http\Controllers\Api\Seller\SellerStockController::class, 'show'])
                    ->middleware('ownership:stock');
                Route::post('/{id}/adjust', [\App\Http\Controllers\Api\Seller\SellerStockController::class, 'adjust'])
                    ->middleware('ownership:stock');
            });

            // ============================================
            // 📈 STATISTIQUES VENDEUR
            // ============================================
            Route::prefix('stats')->group(function () {
                Route::get('/sales', [\App\Http\Controllers\Api\Seller\SellerStatsController::class, 'sales']);
                Route::get('/products', [\App\Http\Controllers\Api\Seller\SellerStatsController::class, 'products']);
                Route::get('/customers', [\App\Http\Controllers\Api\Seller\SellerStatsController::class, 'customers']);
                Route::get('/export', [\App\Http\Controllers\Api\Seller\SellerStatsController::class, 'export']);
            });

            // ============================================
            // 💰 PAYOUTS (VERSEMENTS)
            // ============================================
            Route::prefix('payouts')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Seller\SellerPayoutController::class, 'index']);
                Route::get('/balance', [\App\Http\Controllers\Api\Seller\SellerPayoutController::class, 'balance']);
                Route::post('/request', [\App\Http\Controllers\Api\Seller\SellerPayoutController::class, 'request']);
                Route::get('/{id}', [\App\Http\Controllers\Api\Seller\SellerPayoutController::class, 'show'])
                    ->middleware('ownership:payout');
                Route::post('/{id}/cancel', [\App\Http\Controllers\Api\Seller\SellerPayoutController::class, 'cancel'])
                    ->middleware('ownership:payout');
            });

            

            // ============================================
            // 🔔 NOTIFICATIONS VENDEUR
            // ============================================
            Route::prefix('notifications')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Seller\SellerNotificationController::class, 'index']);
                Route::get('/unread-count', [\App\Http\Controllers\Api\Seller\SellerNotificationController::class, 'unreadCount']);
                Route::post('/mark-all-read', [\App\Http\Controllers\Api\Seller\SellerNotificationController::class, 'markAllAsRead']);
                Route::post('/{id}/read', [\App\Http\Controllers\Api\Seller\SellerNotificationController::class, 'markAsRead'])
                    ->middleware('ownership:notification');
                Route::post('/{id}/unread', [\App\Http\Controllers\Api\Seller\SellerNotificationController::class, 'markAsUnread'])
                    ->middleware('ownership:notification');
                Route::delete('/{id}', [\App\Http\Controllers\Api\Seller\SellerNotificationController::class, 'destroy'])
                    ->middleware('ownership:notification');
            });

        });
}
