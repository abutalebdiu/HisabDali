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

// Public website (SRS Part 1 §4.3). Where the samples of the shop are on, invented products, ads and providers stand beside the real
// ones and are marked; everything a visitor sends reaches somebody (batch 20).

Route::controller(PageController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/features', 'features')->name('site.features');
    Route::get('/business-types', 'businessTypes')->name('site.types');
    Route::get('/business-types/{code}', 'businessType')->name('site.type')->where('code', '[a-z_]+');
    Route::get('/pricing', 'pricing')->name('site.pricing');
    Route::get('/sell', 'sell')->name('site.sell');
    Route::get('/about', 'about')->name('site.about');
    Route::get('/contact', 'contact')->name('site.contact');
    Route::post('/contact', 'contactStore')->middleware('throttle:10,1,site-contact')->name('site.contact.store');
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
        // Batch 19: the code by SMS for both (M01.01, M01.02).
        Route::post('/register/code', 'registerCode')->middleware('throttle:10,1')->name('register.code');
        // Batch 49 (M26.04): the code to the guardian of somebody under 18.
        Route::post('/register/guardian-code', 'registerGuardianCode')->middleware('throttle:10,1')->name('register.guardian_code');
        Route::get('/forgot-password', 'forgotPassword')->name('password.request');
        Route::post('/forgot-password/code', 'forgotCode')->middleware('throttle:10,1')->name('password.code');
        Route::post('/forgot-password', 'forgotStore')->middleware('throttle:10,1')->name('password.store');
    });
    Route::middleware('auth')->group(function () {
        Route::post('/logout', 'logout')->name('logout');
        Route::get('/register/setup', 'setup')->name('register.setup');
        Route::post('/register/setup', 'setupStore')->middleware('throttle:10,1,site-setup')->name('register.setup.store');
        // First log in with a temporary password from the owner (BN-08).
        Route::get('/password/change', 'changePassword')->name('password.change');
        Route::post('/password/change', 'changePasswordStore')->middleware('throttle:10,1')->name('password.change.store');
    });
});

Route::controller(AccountController::class)->prefix('account')->name('account.')->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/orders', 'orders')->name('orders');
    Route::get('/ads', [\App\Modules\Classifieds\Controllers\MyAdController::class, 'index'])->name('ads');
    Route::post('/invites/{invite}/accept', 'acceptInvite')->middleware('auth')->whereUuid('invite')->name('invites.accept');
    Route::post('/invites/{invite}/decline', 'declineInvite')->middleware('auth')->whereUuid('invite')->name('invites.decline');
});

Route::controller(ShopController::class)->prefix('shop')->name('shop.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/products', 'products')->name('products');
    Route::get('/products/{slug}', 'show')->name('show')->where('slug', '[a-z0-9-]+');
    Route::get('/products/{slug}/contact', 'contactSeller')->name('contact')->where('slug', '[a-z0-9-]+');
    Route::post('/products/{slug}/contact', 'contactSellerStore')->middleware('throttle:10,1,shop-contact')->name('contact.store')->where('slug', '[a-z0-9-]+');
    Route::get('/sellers/{slug}', 'seller')->name('seller')->where('slug', '[a-z0-9-]+');
    Route::post('/location', 'location')->middleware('throttle:60,1,shop-location')->name('location');
});

// One market, three parts (owner, 13 December 2026): the shop above, personal
// ads (M80, R2) and service booking (M81, R3) below, with one search and one
// category list. Ads are real since batch 20 (M80.04), service booking since batch 22.

Route::get('/search', [SearchController::class, 'index'])->name('search');

Route::controller(AdController::class)->prefix('ads')->name('ads.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/c/{category}', 'category')->name('category')->where('category', '[a-z0-9_-]+');
    Route::get('/u/{user}', 'person')->name('person')->whereUuid('user');
    Route::get('/safety', 'safety')->name('safety');
    // Batch 19 (M80.02): posting is real; the rest of it stands in app/Modules/Classifieds/routes/site/ads.php.
    Route::get('/rules', [\App\Modules\Classifieds\Controllers\PostAdController::class, 'rules'])->name('rules');
    Route::get('/post', [\App\Modules\Classifieds\Controllers\PostAdController::class, 'create'])->middleware('mobile.proved')->name('create');
    Route::post('/post', [\App\Modules\Classifieds\Controllers\PostAdController::class, 'store'])->middleware(['auth', 'mobile.proved', 'throttle:20,1,ads'])->name('store');
    Route::get('/{slug}', 'show')->name('show')->where('slug', '[a-z0-9-]+');
});

// Service booking (M81, batch 22): the list of services, the providers' own pages, and the booking itself.
Route::prefix('services')->name('services.')->group(function () {
    Route::get('/', [ServiceController::class, 'index'])->name('index');
    Route::get('/c/{category}', [ServiceController::class, 'category'])->name('category')->where('category', '[a-z0-9_-]+');
    Route::get('/policy', [ServiceController::class, 'policy'])->name('policy');
    Route::get('/partner', [\App\Modules\ServiceProviders\Controllers\ProviderPageController::class, 'partner'])->name('partner');
    Route::get('/provider-terms', [\App\Modules\ServiceProviders\Controllers\ProviderPageController::class, 'terms'])->name('provider_terms');
    Route::get('/providers/{slug}', [\App\Modules\ServiceProviders\Controllers\ProviderPageController::class, 'show'])->name('provider')->where('slug', '[a-z0-9-]+');
    Route::get('/bookings/{number}', [\App\Modules\ServiceBookings\Controllers\BuyerBookingController::class, 'show'])->name('booking')->where('number', 'SB-[0-9]{6}-[0-9]{4,6}');
    Route::get('/{slug}', [ServiceController::class, 'show'])->name('show')->where('slug', '[a-z0-9-]+');
    Route::get('/{slug}/book', [\App\Modules\ServiceBookings\Controllers\BookController::class, 'create'])->name('book')->where('slug', '[a-z0-9-]+');
    Route::post('/{slug}/book', [\App\Modules\ServiceBookings\Controllers\BookController::class, 'store'])->middleware('throttle:10,1,services')->name('book.store')->where('slug', '[a-z0-9-]+');
});

// Public app version check (M25.07): an app that must update may not be signed in.
Route::get('/app/version', \App\Modules\AppVersions\Controllers\AppVersionCheckController::class)
    ->middleware('throttle:60,1')->name('app_version');

// Website-area routes from modules (routes/site/*.php): account devices, delete,
// number change, consents, the public location API.
foreach (Modules::routeFiles('site') as $moduleRoutes) {
    require $moduleRoutes;
}
