<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\DeliveryFeeController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderDisputeController;
use App\Http\Controllers\Api\PrintJobController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\ShopFollowerController;
use App\Http\Controllers\Api\VerificationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'marketplace-api',
    'database' => config('database.default'),
]));

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);
Route::get('/search', [ProductController::class, 'index']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/banners', [BannerController::class, 'index']);
Route::get('/shops', [ShopController::class, 'index']);
Route::get('/shops/{shop}', [ShopController::class, 'show'])->whereNumber('shop');

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:3,1');
    Route::post('/phone/request', [AuthController::class, 'requestPhoneOtp'])->middleware('throttle:5,1');
    Route::post('/send-otp', [AuthController::class, 'sendOtp'])->middleware('throttle:5,1');
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
    Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('throttle:30,1');
        Route::post('/logout-all', [AuthController::class, 'logoutAll'])->middleware('throttle:30,1');
        Route::patch('/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:20,1');
        Route::post('/phone/verify', [AuthController::class, 'verifyPhoneOtp'])->middleware('throttle:10,1');
        Route::post('/profile/complete', [AuthController::class, 'completeProfile'])->middleware('throttle:10,1');
        Route::post('/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
        Route::post('/link-phone', [AuthController::class, 'linkPhone'])->middleware('throttle:5,1');
    });
});

Route::middleware(['auth:sanctum', 'active.user'])->get('/user/me', fn (Request $request) => response()->json(['user' => $request->user()]));

Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
    Route::get('/conversations', [ChatController::class, 'index']);
    Route::post('/conversations', [ChatController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/conversations/{conversation}/messages', [ChatController::class, 'messages']);
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'send'])->middleware('throttle:60,1');
    Route::post('/conversations/{conversation}/read', [ChatController::class, 'markRead'])->middleware('throttle:30,1');
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->middleware('throttle:30,1');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->middleware('throttle:30,1');
    Route::post('/analytics/track', [AnalyticsController::class, 'track'])->middleware('throttle:100,1');

    // Favorites
    Route::get('/favorites', [FavoriteController::class, 'index']);
    Route::post('/favorites', [FavoriteController::class, 'store'])->middleware('throttle:30,1');
    Route::post('/favorites/check', [FavoriteController::class, 'check'])->middleware('throttle:60,1');
    Route::delete('/favorites/{favorite}', [FavoriteController::class, 'destroy'])->middleware('throttle:30,1');

    // Shop Followers
    Route::get('/shops/followed', [ShopFollowerController::class, 'index']);
    Route::post('/shops/follow', [ShopFollowerController::class, 'store'])->middleware('throttle:30,1');
    Route::post('/shops/follow/check', [ShopFollowerController::class, 'check'])->middleware('throttle:60,1');
    Route::delete('/shops/follow/{follower}', [ShopFollowerController::class, 'destroy'])->middleware('throttle:30,1');
    Route::get('/shops/{shop}/followers', [ShopFollowerController::class, 'followers']);

    // Addresses
    Route::get('/addresses', [AddressController::class, 'index']);
    Route::post('/addresses', [AddressController::class, 'store'])->middleware('throttle:20,1');
    Route::put('/addresses/{address}', [AddressController::class, 'update'])->middleware('throttle:20,1');
    Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->middleware('throttle:20,1');
    Route::post('/addresses/{address}/default', [AddressController::class, 'setDefault'])->middleware('throttle:30,1');
});

Route::middleware(['auth:sanctum', 'active.user'])->prefix('shop')->group(function (): void {
    Route::get('/me', [ShopController::class, 'showMine']);
    Route::post('/', [ShopController::class, 'store'])->middleware(['role:user,admin', 'throttle:5,1']);
    Route::patch('/me', [ShopController::class, 'updateMine'])->middleware('throttle:20,1');
});

// Verification submission must stay open to sellers whose shop is not yet
// verified; only product management requires a verified shop.
Route::middleware(['auth:sanctum', 'seller.or.admin'])->prefix('seller')->group(function (): void {
    Route::get('/me', fn (Request $request) => response()->json(['user' => $request->user(), 'shop' => $request->user()->shop]));
    Route::get('/verification', [VerificationController::class, 'mine']);
    Route::post('/verification', [VerificationController::class, 'submit'])->middleware('throttle:5,1');
});

Route::middleware(['auth:sanctum', 'verified.seller.or.admin'])->prefix('seller')->group(function (): void {
    Route::get('/products', [ProductController::class, 'sellerIndex']);
    Route::post('/products', [ProductController::class, 'store'])->middleware('throttle:20,1');
    Route::patch('/products/{product}', [ProductController::class, 'update'])->middleware('throttle:30,1');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->middleware('throttle:10,1');
});

Route::middleware(['auth:sanctum', 'verified.seller.or.admin'])->prefix('business')->group(function (): void {
    Route::get('/inventory', [BusinessController::class, 'inventory']);
    Route::get('/inventory/movements', [BusinessController::class, 'inventoryMovements']);
    Route::post('/inventory/adjust', [BusinessController::class, 'adjustInventory'])->middleware('throttle:30,1');
    Route::post('/pos/sales', [BusinessController::class, 'posSale'])->middleware('throttle:60,1');
    Route::get('/print-jobs', [PrintJobController::class, 'index']);
    Route::post('/print-jobs', [PrintJobController::class, 'store'])->middleware('throttle:30,1');
    Route::post('/print-jobs/{printJob}/retry', [PrintJobController::class, 'retry'])->middleware('throttle:30,1');
    Route::post('/print-jobs/{printJob}/printed', [PrintJobController::class, 'markPrinted'])->middleware('throttle:30,1');
    Route::post('/print-jobs/{printJob}/discard', [PrintJobController::class, 'discard'])->middleware('throttle:30,1');
    Route::get('/expenses', [BusinessController::class, 'expenses']);
    Route::post('/expenses', [BusinessController::class, 'createExpense'])->middleware('throttle:20,1');
    Route::delete('/expenses/{expense}', [BusinessController::class, 'deleteExpense'])->middleware('throttle:20,1');
    Route::get('/reports/summary', [ReportController::class, 'summary']);
});

Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    // Buyer-scoped transitions mirroring the web cancel/complete flows.
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:10,1');
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->middleware('throttle:10,1');
    // Dispute / return cases (buyer opens, seller responds, admin resolves).
    Route::post('/orders/{order}/disputes', [OrderDisputeController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/disputes', [OrderDisputeController::class, 'index']);
    Route::get('/disputes/{dispute}', [OrderDisputeController::class, 'show']);
    Route::post('/disputes/{dispute}/respond', [OrderDisputeController::class, 'respond'])->middleware('throttle:20,1');
});

Route::middleware(['auth:sanctum', 'role:seller,admin'])->group(function (): void {
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->middleware('throttle:30,1');
});

Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function (): void {
    Route::get('/me', fn (Request $request) => response()->json(['user' => $request->user()]));
    Route::get('/verifications', [VerificationController::class, 'index']);
    Route::get('/verifications/{verification}', [VerificationController::class, 'show']);
    Route::post('/verifications/{verification}/review', [VerificationController::class, 'review'])->middleware('throttle:30,1');
    Route::get('/reports/summary', [ReportController::class, 'summary']);
    Route::get('/disputes', [OrderDisputeController::class, 'index']);
    Route::post('/disputes/{dispute}/resolve', [OrderDisputeController::class, 'resolve'])->middleware('throttle:30,1');
    Route::apiResource('/delivery-fees', DeliveryFeeController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('throttle:30,1');
    Route::apiResource('/coupons', CouponController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('throttle:30,1');
});

Route::middleware(['auth:sanctum', 'active.user'])->prefix('coupons')->group(function (): void {
    Route::post('/validate', [CouponController::class, 'validateCoupon'])->middleware('throttle:10,1');
});
