<?php

use App\Http\Controllers\Web\AbuseReportController;
use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AdminCouponController;
use App\Http\Controllers\Web\AdminDeliveryFeeController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BusinessController;
use App\Http\Controllers\Web\CartController;
use App\Http\Controllers\Web\ChatController;
use App\Http\Controllers\Web\ContentController;
use App\Http\Controllers\Web\MarketplaceController;
use App\Http\Controllers\Web\OfferController;
use App\Http\Controllers\Web\OperationsController;
use App\Http\Controllers\Web\PrintJobController;
use App\Http\Controllers\Web\ProductController;
use App\Http\Controllers\Web\ReviewController;
use App\Http\Controllers\Web\RoleController;
use App\Http\Controllers\Web\SellController;
use App\Http\Controllers\Web\ShopController;
use App\Http\Controllers\Web\UserController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', [MarketplaceController::class, 'home'])->name('home');
Route::get('/robots.txt', function () {
    return response("User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /seller\nDisallow: /profile\nDisallow: /checkout\nSitemap: ".url('/sitemap.xml')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('seo.robots');
Route::get('/sitemap.xml', function () {
    $urls = collect([url('/'), url('/products'), url('/categories'), url('/shops')]);
    if (DB::getSchemaBuilder()->hasTable('products')) {
        $urls = $urls->merge(DB::table('products')->where('status', 'active')->pluck('id')->map(fn ($id) => url('/products/'.$id)));
    }
    if (DB::getSchemaBuilder()->hasTable('shops')) {
        $urls = $urls->merge(DB::table('shops')->where('verified', true)->pluck('id')->map(fn ($id) => url('/shops/'.$id)));
    }
    $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($urls->unique() as $url) {
        $xml .= '<url><loc>'.e($url).'</loc></url>';
    }

    return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('seo.sitemap');
Route::get('/media/{path}', [MarketplaceController::class, 'media'])->where('path', '.*')->name('media.product');
Route::get('/products', [MarketplaceController::class, 'products'])->name('products.index');
Route::get('/search', [MarketplaceController::class, 'products'])->name('search');
Route::get('/products/{product}', [MarketplaceController::class, 'product'])->name('products.show');
Route::get('/categories/{category?}', [UserController::class, 'categories'])->name('categories.index');
Route::get('/shops', [ShopController::class, 'index'])->name('shops.index');
Route::get('/shops/{shop}', [ShopController::class, 'show'])->name('shops.show');
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/{product}', [CartController::class, 'add'])->name('cart.add')->middleware('throttle:30,1');
Route::put('/cart', [CartController::class, 'update'])->name('cart.update')->middleware('throttle:30,1');
Route::delete('/cart/{product}', [CartController::class, 'remove'])->name('cart.remove')->middleware('throttle:30,1');
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::post('/login/phone/request', [AuthController::class, 'requestPhoneLoginOtp'])->name('login.phone.request')->middleware('throttle:5,1');
    Route::post('/login/phone/verify', [AuthController::class, 'verifyPhoneLogin'])->name('login.phone.verify')->middleware('throttle:10,1');
    Route::post('/forgot-password', [AuthController::class, 'sendPasswordReset'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
});
Route::middleware(['auth', 'active.user'])->group(function (): void {
    Route::get('/dashboard', [MarketplaceController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile/complete', [AuthController::class, 'showProfileCompletion'])->name('profile.complete');
    Route::get('/verify-phone', [AuthController::class, 'showVerifyPhone'])->name('verify.phone');
    Route::post('/profile/phone/request', [AuthController::class, 'requestPhoneOtp'])->name('profile.phone.request')->middleware('throttle:5,1');
    Route::post('/profile/phone/verify', [AuthController::class, 'verifyPhoneOtp'])->name('profile.phone.verify')->middleware('throttle:10,1');
    Route::post('/profile/complete', [AuthController::class, 'completeProfile'])->name('profile.complete.store')->middleware('throttle:10,1');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('throttle:30,1');
    Route::get('/checkout', [CartController::class, 'checkout'])->name('checkout')->middleware('throttle:30,1');
    Route::post('/checkout', [CartController::class, 'placeOrder'])->name('checkout.place')->middleware('throttle:10,1');
    Route::get('/orders', [CartController::class, 'orders'])->name('orders.index');
    Route::get('/orders/{order}', [CartController::class, 'order'])->name('orders.show');
    Route::post('/orders/{order}/cancel', [CartController::class, 'cancelOrder'])->name('orders.cancel')->middleware('throttle:10,1');
    Route::post('/orders/{order}/complete', [CartController::class, 'completeOrder'])->name('orders.complete')->middleware('throttle:10,1');
    Route::get('/favorites', [UserController::class, 'favorites'])->name('favorites.index');
    Route::get('/notifications', [UserController::class, 'notifications'])->name('notifications.index');
    Route::get('/chats', [OperationsController::class, 'user'])->defaults('screen', 'chats')->name('chats.index');
    Route::post('/chats/start', [ChatController::class, 'start'])->name('chats.start')->middleware('throttle:20,1');
    Route::get('/chats/{conversation}', [ChatController::class, 'show'])->name('chats.show');
    Route::post('/chats/{conversation}/messages', [ChatController::class, 'store'])->name('chats.messages.store')->middleware('throttle:30,1');
    Route::get('/offers', [OfferController::class, 'index'])->name('offers.index');
    Route::post('/offers', [OfferController::class, 'store'])->name('offers.store')->middleware('throttle:10,1');
    Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::post('/products/{product}/reviews', [ReviewController::class, 'store'])->name('reviews.store')->middleware('throttle:10,1');
    Route::post('/orders/{order}/reviews', [ReviewController::class, 'storeForOrder'])->name('orders.reviews.store')->middleware('throttle:10,1');
    Route::get('/sell', [SellController::class, 'create'])->name('sell.create');
    Route::post('/sell', [SellController::class, 'store'])->name('sell.store')->middleware('throttle:10,1');
    Route::get('/sell/{product}/edit', [SellController::class, 'edit'])->name('sell.edit');
    Route::put('/sell/{product}', [SellController::class, 'update'])->name('sell.update')->middleware('throttle:30,1');
    Route::get('/report/{type}/{id}', [AbuseReportController::class, 'create'])->name('reports.create');
    Route::post('/reports', [AbuseReportController::class, 'store'])->name('reports.store')->middleware('throttle:10,1');
    Route::get('/profile', [AuthController::class, 'showProfile'])->name('profile.index');
    Route::post('/profile', [AuthController::class, 'updateProfile'])->name('profile.update')->middleware('throttle:20,1');
    Route::get('/addresses', [UserController::class, 'addresses'])->name('addresses.index');
    Route::get('/help', [OperationsController::class, 'user'])->defaults('screen', 'help')->name('help.index');
    Route::post('/favorites/{product}/toggle', [OperationsController::class, 'toggleFavorite'])->name('favorites.toggle')->middleware('throttle:30,1');
    Route::post('/addresses', [OperationsController::class, 'storeAddress'])->name('addresses.store')->middleware('throttle:20,1');
    Route::put('/addresses/{address}', [UserController::class, 'updateAddress'])->name('addresses.update')->middleware('throttle:20,1');
    Route::delete('/addresses/{address}', [OperationsController::class, 'deleteAddress'])->name('addresses.destroy')->middleware('throttle:20,1');
    Route::post('/addresses/{address}/default', [UserController::class, 'setDefaultAddress'])->name('addresses.default')->middleware('throttle:30,1');
    Route::post('/notifications/read-all', [OperationsController::class, 'markNotificationsRead'])->name('notifications.read-all')->middleware('throttle:30,1');
    Route::post('/notifications/{notification}/read', [UserController::class, 'markNotificationRead'])->name('notifications.read')->middleware('throttle:30,1');
    Route::post('/shops/{shop}/follow', [ShopController::class, 'toggleFollow'])->name('shops.follow')->middleware('throttle:30,1');
    Route::post('/shops/{shop}/chat', [ShopController::class, 'startChat'])->name('shops.chat')->middleware('throttle:20,1');
    Route::middleware('role:user,admin')->group(function (): void {
        Route::get('/seller/shop/create', [RoleController::class, 'createShop'])->name('seller.shop.create');
        Route::post('/seller/shop', [RoleController::class, 'storeShop'])->name('seller.shop.store')->middleware('throttle:5,1');
    });
    Route::middleware('seller')->group(function (): void {
        Route::get('/seller/verification', [RoleController::class, 'verification'])->name('seller.verification');
        Route::post('/seller/verification', [RoleController::class, 'submitVerification'])->name('seller.verification.submit')->middleware('throttle:5,1');
    });
    Route::middleware('verified.seller.or.admin')->prefix('seller/products')->group(function (): void {
        Route::get('/', [ProductController::class, 'index'])->name('seller.products.index');
        Route::get('/create', [ProductController::class, 'create'])->name('seller.products.create');
        Route::post('/', [ProductController::class, 'store'])->name('seller.products.store')->middleware('throttle:20,1');
        Route::get('/{product}/edit', [ProductController::class, 'edit'])->name('seller.products.edit');
        Route::put('/{product}', [ProductController::class, 'update'])->name('seller.products.update')->middleware('throttle:30,1');
        Route::delete('/{product}', [ProductController::class, 'destroy'])->name('seller.products.destroy')->middleware('throttle:10,1');
    });
    Route::middleware('verified.seller.or.admin')->prefix('seller')->group(function (): void {
        Route::get('/inventory', [BusinessController::class, 'inventory'])->name('seller.inventory');
        Route::get('/inventory/movements', [BusinessController::class, 'inventoryMovements'])->name('seller.inventory.movements');
        Route::post('/inventory/{product}/adjust', [BusinessController::class, 'adjust'])->name('seller.inventory.adjust')->middleware('throttle:30,1');
        Route::get('/pos', [BusinessController::class, 'pos'])->name('seller.pos');
        Route::post('/pos', [BusinessController::class, 'sale'])->name('seller.pos.sale')->middleware('throttle:60,1');
        Route::post('/print-jobs', [PrintJobController::class, 'store'])->name('seller.print-jobs.store')->middleware('throttle:30,1');
        Route::post('/print-jobs/{printJob}/printed', [PrintJobController::class, 'markPrinted'])->name('seller.print-jobs.printed')->middleware('throttle:30,1');
        Route::post('/print-jobs/{printJob}/discard', [PrintJobController::class, 'discard'])->name('seller.print-jobs.discard')->middleware('throttle:30,1');
        Route::get('/expenses', [BusinessController::class, 'expenses'])->name('seller.expenses');
        Route::post('/expenses', [BusinessController::class, 'expense'])->name('seller.expenses.store')->middleware('throttle:20,1');
        Route::get('/reports', [BusinessController::class, 'reports'])->name('seller.reports');
        Route::get('/orders', [OperationsController::class, 'seller'])->defaults('screen', 'orders')->name('seller.orders');
        Route::post('/orders/{order}/status/{status}', [OperationsController::class, 'updateOrderStatus'])->name('seller.orders.status')->middleware('throttle:30,1');
        Route::get('/offers', [OfferController::class, 'index'])->name('seller.offers');
        Route::post('/offers/{offer}/review', [OfferController::class, 'review'])->name('seller.offers.review')->middleware('throttle:30,1');
        Route::get('/customers', [OperationsController::class, 'seller'])->defaults('screen', 'customers')->name('seller.customers');
        Route::get('/analytics', [OperationsController::class, 'seller'])->defaults('screen', 'analytics')->name('seller.analytics');
        Route::get('/settings', [ContentController::class, 'sellerSettings'])->name('seller.settings');
        // Multipart forms (especially logo/cover uploads) arrive as POST on PHP.
        // Keep PUT compatibility while accepting the browser's actual request.
        Route::match(['post', 'put'], '/settings', [ContentController::class, 'updateSellerSettings'])->name('seller.settings.update')->middleware('throttle:20,1');
    });
    Route::middleware('seller')->prefix('seller')->group(function (): void {
        Route::get('/', [BusinessController::class, 'dashboard'])->name('seller.dashboard');
    });
    Route::middleware('admin')->prefix('admin')->group(function (): void {
        Route::get('/', [AdminController::class, 'dashboard'])->name('admin.dashboard');
        Route::get('/verifications', [RoleController::class, 'adminVerifications'])->name('admin.verifications');
        Route::get('/verifications/{verification}', [RoleController::class, 'adminVerificationDetail'])->name('admin.verifications.show');
        Route::post('/verifications/{verification}/review', [RoleController::class, 'reviewVerification'])->name('admin.verifications.review')->middleware('throttle:30,1');
        Route::get('/users', [OperationsController::class, 'admin'])->defaults('screen', 'users')->name('admin.users');
        Route::get('/users/{user}', [OperationsController::class, 'adminUserDetail'])->name('admin.users.show');
        Route::post('/users/{user}/status/{status}', [OperationsController::class, 'updateUserStatus'])->name('admin.users.status')->middleware('throttle:30,1');
        Route::get('/shops', [OperationsController::class, 'admin'])->defaults('screen', 'shops')->name('admin.shops');
        Route::get('/shops/{shop}', [OperationsController::class, 'adminShopDetail'])->name('admin.shops.show');
        Route::post('/shops/{shop}/status/{status}', [OperationsController::class, 'updateShopStatus'])->name('admin.shops.status')->middleware('throttle:30,1');
        Route::get('/products', [OperationsController::class, 'admin'])->defaults('screen', 'products')->name('admin.products');
        Route::get('/products/create', [ProductController::class, 'adminCreate'])->name('admin.products.create');
        Route::post('/products', [ProductController::class, 'adminStore'])->name('admin.products.store')->middleware('throttle:20,1');
        Route::get('/products/{product}/edit', [ProductController::class, 'adminEdit'])->name('admin.products.edit');
        Route::put('/products/{product}', [ProductController::class, 'adminUpdate'])->name('admin.products.update')->middleware('throttle:30,1');
        Route::delete('/products/{product}', [ProductController::class, 'adminDestroy'])->name('admin.products.destroy')->middleware('throttle:10,1');
        Route::post('/products/{product}/status/{status}', [OperationsController::class, 'updateProductStatus'])->name('admin.products.status')->middleware('throttle:30,1');
        Route::get('/orders', [OperationsController::class, 'admin'])->defaults('screen', 'orders')->name('admin.orders');
        Route::post('/orders/{order}/status/{status}', [OperationsController::class, 'updateOrderStatus'])->name('admin.orders.status')->middleware('throttle:30,1');
        Route::get('/reports', [AbuseReportController::class, 'index'])->name('admin.reports');
        Route::post('/reports/{report}/review', [AbuseReportController::class, 'review'])->name('admin.reports.review')->middleware('throttle:30,1');
        Route::get('/categories', [OperationsController::class, 'admin'])->defaults('screen', 'categories')->name('admin.categories');
        Route::post('/categories', [OperationsController::class, 'storeCategory'])->name('admin.categories.store')->middleware('throttle:20,1');
        Route::get('/categories/{category}/edit', [OperationsController::class, 'editCategory'])->name('admin.categories.edit');
        Route::put('/categories/{category}', [OperationsController::class, 'updateCategory'])->name('admin.categories.update')->middleware('throttle:30,1');
        Route::delete('/categories/{category}', [OperationsController::class, 'deleteCategory'])->name('admin.categories.destroy')->middleware('throttle:10,1');
        Route::post('/categories/{category}/toggle', [OperationsController::class, 'toggleCategory'])->name('admin.categories.toggle')->middleware('throttle:30,1');
        Route::get('/banners', [ContentController::class, 'banners'])->name('admin.banners');
        Route::post('/banners', [ContentController::class, 'storeBanner'])->name('admin.banners.store')->middleware('throttle:20,1');
        Route::post('/banners/{banner}/toggle', [ContentController::class, 'toggleBanner'])->name('admin.banners.toggle')->middleware('throttle:30,1');
        Route::get('/coupons', [AdminCouponController::class, 'index'])->name('admin.coupons');
        Route::post('/coupons', [AdminCouponController::class, 'store'])->name('admin.coupons.store')->middleware('throttle:20,1');
        Route::put('/coupons/{coupon}', [AdminCouponController::class, 'update'])->name('admin.coupons.update')->middleware('throttle:30,1');
        Route::delete('/coupons/{coupon}', [AdminCouponController::class, 'destroy'])->name('admin.coupons.destroy')->middleware('throttle:10,1');
        Route::get('/delivery-fees', [AdminDeliveryFeeController::class, 'index'])->name('admin.delivery-fees');
        Route::post('/delivery-fees', [AdminDeliveryFeeController::class, 'store'])->name('admin.delivery-fees.store')->middleware('throttle:20,1');
        Route::put('/delivery-fees/{deliveryFee}', [AdminDeliveryFeeController::class, 'update'])->name('admin.delivery-fees.update')->middleware('throttle:30,1');
        Route::delete('/delivery-fees/{deliveryFee}', [AdminDeliveryFeeController::class, 'destroy'])->name('admin.delivery-fees.destroy')->middleware('throttle:10,1');
        Route::get('/settings', [ContentController::class, 'settings'])->name('admin.settings');
        Route::put('/settings/{setting}', [ContentController::class, 'updateSetting'])->name('admin.settings.update')->middleware('throttle:30,1');
    });
});
