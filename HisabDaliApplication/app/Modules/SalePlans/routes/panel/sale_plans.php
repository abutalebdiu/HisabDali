<?php

// M63.05 Selling by instalments (/panel/sale_plans). Added by hand (batch 38). Loaded by routes/panel.php inside its group. While M63 or, since batch 42 (M71.04), M71 is on for the business, each with its own keys (Support\PlanShop).

use App\Modules\SalePlans\Controllers\SalePlanController;
use App\Modules\SalePlans\Middleware\PlanKey;
use Illuminate\Support\Facades\Route;

Route::prefix('sale_plans')->name('sale_plans.')->middleware(['module:M63,M71', 'permission:commerce.phone_shop.plan.view,commerce.furniture.plan.view', PlanKey::class.':view'])->whereUuid(['salePlan', 'collection'])->controller(SalePlanController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/report', 'report')->name('report');
    // The same figures, in the list of reports of a furniture workshop.
    Route::get('/figures', 'report')->name('figures');
    Route::get('/{salePlan}', 'show')->name('show');
    Route::get('/{salePlan}/card', 'card')->name('card');
    Route::get('/{salePlan}/receipt/{collection}', 'receipt')->name('receipt');

    Route::middleware(['permission:commerce.phone_shop.plan.manage,commerce.furniture.plan.manage', PlanKey::class.':manage'])->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{salePlan}/pay', 'pay')->name('pay');
        Route::get('/{salePlan}/edit', 'edit')->name('edit');
        Route::put('/{salePlan}', 'update')->name('update');
        Route::put('/{salePlan}/details', 'details')->name('details');
    });
});
