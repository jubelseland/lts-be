<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Pwa\AnnouncementController;
use App\Http\Controllers\Api\V1\Pwa\MarketplaceController;
use App\Http\Controllers\Api\V1\Pwa\SharedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::middleware(['tenant', 'api-access:allow-admin', 'subscription'])->prefix('pwa')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/ssb-profile', [SharedController::class, 'ssbProfile']);
        Route::get('/admin-contacts', [SharedController::class, 'adminContacts']);
        Route::get('/home/banners', [SharedController::class, 'banners'])->middleware('feature:public_content');
        Route::get('/home/banners/{banner}', [SharedController::class, 'banner'])->middleware('feature:public_content');
        Route::post('/push-tokens', [SharedController::class, 'markPushToken']);
        Route::delete('/push-tokens/{registration}', [SharedController::class, 'removePushToken']);

        Route::get('/announcements', [AnnouncementController::class, 'index'])->middleware('feature:announcement');
        Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->middleware('feature:announcement');

        Route::prefix('marketplace')->middleware('feature:marketplace')->group(function (): void {
            Route::get('/categories', [MarketplaceController::class, 'marketplaceCategories']);
            Route::get('/products/search', [MarketplaceController::class, 'marketplaceProductSearch']);
            Route::get('/products', [MarketplaceController::class, 'marketplaceProducts']);
            Route::get('/products/{product}', [MarketplaceController::class, 'marketplaceProduct']);
            Route::get('/qris', [MarketplaceController::class, 'marketplaceQris']);
            Route::get('/favorites', [MarketplaceController::class, 'marketplaceFavorites']);
            Route::post('/products/{product}/favorite', [MarketplaceController::class, 'toggleMarketplaceFavorite']);
            Route::delete('/products/{product}/favorite', [MarketplaceController::class, 'removeMarketplaceFavorite']);
            Route::get('/cart', [MarketplaceController::class, 'marketplaceCart']);
            Route::post('/cart/items', [MarketplaceController::class, 'addMarketplaceCartItem']);
            Route::patch('/cart/items/{item}', [MarketplaceController::class, 'updateMarketplaceCartItem']);
            Route::delete('/cart/items/{item}', [MarketplaceController::class, 'removeMarketplaceCartItem']);
            Route::delete('/cart', [MarketplaceController::class, 'clearMarketplaceCart']);
            Route::post('/orders', [MarketplaceController::class, 'storeMarketplaceOrder']);
            Route::get('/orders', [MarketplaceController::class, 'marketplaceOrders']);
            Route::get('/orders/{order}', [MarketplaceController::class, 'marketplaceOrder']);
            Route::post('/orders/{order}/cancel', [MarketplaceController::class, 'cancelMarketplaceOrder']);
        });

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::delete('/notifications', [NotificationController::class, 'deleteAll']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::delete('/notifications/{id}', [NotificationController::class, 'delete']);
    });
});
