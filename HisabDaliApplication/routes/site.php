<?php

use App\Http\Controllers\Site\AccountController;
use App\Http\Controllers\Site\AdController;
use App\Http\Controllers\Site\AuthPageController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SearchController;
use App\Http\Controllers\Site\ServiceController;
use App\Http\Controllers\Site\ShopController;
use App\Support\Modules\Modules;
use Illuminate\Support\Facades\Route;

// Public website (MS1a part 1, SRS Part 1 §4.3). UI only for now: forms check
// their fields and move to the next screen so every journey can be walked,
// but nothing is saved or sent, and the shop uses sample products.

Route::controller(PageController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/features', 'features')->name('site.features');
    Route::get('/business-types', 'businessTypes')->name('site.types');
    Route::get('/business-types/{code}', 'businessType')->name('site.type')->where('code', '[a-z_]+');
    Route::get('/pricing', 'pricing')->name('site.pricing');
    Route::get('/sell', 'sell')->name('site.sell');
    Route::get('/about', 'about')->name('site.about');
    Route::get('/contact', 'contact')->name('site.contact');
    Route::post('/contact', 'contactStore')->name('site.contact.store');
    Route::get('/help', 'help')->name('site.help');
    Route::get('/terms', 'terms')->name('site.terms');
    Route::get('/privacy', 'privacy')->name('site.privacy');
});

// Accounts (M01). Log in and sign up only when signed out; step 3 "শুরু করুন" needs the account.
Route::controller(AuthPageController::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', 'login')->name('login');
        Route::post('/login', 'loginStore')->middleware('throttle:30,1')->name('login.store');
        Route::get('/register', 'register')->name('register');
        Route::post('/register', 'registerStore')->middleware('throttle:10,1')->name('register.store');
        Route::get('/forgot-password', 'forgotPassword')->name('password.request');
        Route::post('/forgot-password', 'forgotStore')->name('password.store');
    });
    Route::middleware('auth')->group(function () {
        Route::post('/logout', 'logout')->name('logout');
        Route::get('/register/setup', 'setup')->name('register.setup');
        Route::post('/register/setup', 'setupStore')->name('register.setup.store');
        // First log in with a temporary password from the owner (BN-08).
        Route::get('/password/change', 'changePassword')->name('password.change');
        Route::post('/password/change', 'changePasswordStore')->middleware('throttle:10,1')->name('password.change.store');
    });
});

Route::controller(AccountController::class)->prefix('account')->name('account.')->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/orders', 'orders')->name('orders');
    Route::get('/ads', 'ads')->name('ads');
    Route::post('/invites/{invite}/accept', 'acceptInvite')->middleware('auth')->whereUuid('invite')->name('invites.accept');
    Route::post('/invites/{invite}/decline', 'declineInvite')->middleware('auth')->whereUuid('invite')->name('invites.decline');
});

Route::controller(ShopController::class)->prefix('shop')->name('shop.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/products', 'products')->name('products');
    Route::get('/products/{slug}', 'show')->name('show')->where('slug', '[a-z0-9-]+');
    Route::get('/products/{slug}/contact', 'contactSeller')->name('contact')->where('slug', '[a-z0-9-]+');
    Route::post('/products/{slug}/contact', 'contactSellerStore')->name('contact.store')->where('slug', '[a-z0-9-]+');
    Route::get('/sellers/{slug}', 'seller')->name('seller')->where('slug', '[a-z0-9-]+');
    Route::get('/cart', 'cart')->name('cart');
    Route::post('/cart', 'add')->name('cart.add');
    Route::post('/cart/update', 'update')->name('cart.update');
    Route::get('/checkout', 'checkout')->name('checkout');
    Route::post('/checkout', 'placeOrder')->name('checkout.store');
    Route::get('/orders/{number}', 'order')->name('order')->where('number', 'HD-[0-9]{6}-[0-9]{4}');
    Route::get('/track', 'track')->name('track');
    Route::get('/wishlist', 'wishlist')->name('wishlist');
    Route::post('/wishlist', 'wishlistToggle')->name('wishlist.toggle');
    Route::post('/location', 'location')->name('location');
});

// One market, three parts (owner, 13 December 2026): the shop above, personal
// ads (M80, R2) and service booking (M81, R3) below, with one search and one
// category list. Sample data in MS1a; nothing is saved or sent.

Route::get('/search', [SearchController::class, 'index'])->name('search');

Route::controller(AdController::class)->prefix('ads')->name('ads.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/c/{category}', 'category')->name('category')->where('category', '[a-z-]+');
    Route::get('/post', 'create')->name('create');
    Route::post('/post', 'store')->name('store');
    Route::get('/{slug}', 'show')->name('show')->where('slug', '[a-z0-9-]+');
});

Route::controller(ServiceController::class)->prefix('services')->name('services.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/c/{category}', 'category')->name('category')->where('category', '[a-z-]+');
    Route::get('/providers/{slug}', 'provider')->name('provider')->where('slug', '[a-z0-9-]+');
    Route::get('/bookings/{number}', 'booking')->name('booking')->where('number', 'SB-[0-9]{6}-[0-9]{4}');
    Route::get('/{slug}', 'show')->name('show')->where('slug', '[a-z0-9-]+');
    Route::get('/{slug}/book', 'book')->name('book')->where('slug', '[a-z0-9-]+');
    Route::post('/{slug}/book', 'bookStore')->name('book.store')->where('slug', '[a-z0-9-]+');
});

// Public app version check (M25.07): an app that must update may not be signed in.
Route::get('/app/version', \App\Modules\AppVersions\Controllers\AppVersionCheckController::class)
    ->middleware('throttle:60,1')->name('app_version');

// Website-area routes from modules (routes/site/*.php): account devices, delete,
// number change, consents, the public location API.
foreach (Modules::routeFiles('site') as $moduleRoutes) {
    require $moduleRoutes;
}
