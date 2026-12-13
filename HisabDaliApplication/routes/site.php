<?php

use App\Http\Controllers\Site\AccountController;
use App\Http\Controllers\Site\AuthPageController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\ShopController;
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

Route::controller(AuthPageController::class)->group(function () {
    Route::get('/login', 'login')->name('login');
    Route::post('/login', 'loginStore')->name('login.store');
    Route::post('/logout', 'logout')->name('logout');
    Route::get('/register', 'register')->name('register');
    Route::post('/register', 'registerStore')->name('register.store');
    Route::get('/register/setup', 'setup')->name('register.setup');
    Route::post('/register/setup', 'setupStore')->name('register.setup.store');
    Route::get('/forgot-password', 'forgotPassword')->name('password.request');
    Route::post('/forgot-password', 'forgotStore')->name('password.store');
});

Route::controller(AccountController::class)->prefix('account')->name('account.')->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/orders', 'orders')->name('orders');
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
