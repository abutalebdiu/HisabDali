<?php

// M19.04 A courier's server tells that something moved. Added by hand (batch 17). Loaded by routes/site.php: URL /courier/notice/{key},
// route name courier.notice. No session, no cookie, no CSRF field (see CourierNoticeController).

use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\SetLocale;
use App\Modules\Couriers\Controllers\CourierNoticeController;
use App\Modules\Couriers\Support\CourierSettings;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::post('/courier/notice/{key}', CourierNoticeController::class)->where('key', '[A-Za-z0-9]{40}')->name('courier.notice')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, SetLocale::class, RequirePasswordChange::class])
    ->middleware('throttle:'.(int) CourierSettings::get('notices_per_minute').',1');
