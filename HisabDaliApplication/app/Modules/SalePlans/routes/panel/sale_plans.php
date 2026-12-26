<?php

// M63.05 Selling by instalments (/panel/sale_plans). Added by hand (batch 38). Loaded by routes/panel.php inside its group. Only while M63 is on for the business.

use App\Modules\SalePlans\Controllers\SalePlanController;
use Illuminate\Support\Facades\Route;

Route::prefix('sale_plans')->name('sale_plans.')->middleware(['module:M63', 'permission:commerce.phone_shop.plan.view'])->whereUuid(['salePlan', 'collection'])->controller(SalePlanController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/report', 'report')->name('report');
    Route::get('/{salePlan}', 'show')->name('show');
    Route::get('/{salePlan}/card', 'card')->name('card');
    Route::get('/{salePlan}/receipt/{collection}', 'receipt')->name('receipt');

    Route::middleware('permission:commerce.phone_shop.plan.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{salePlan}/pay', 'pay')->name('pay');
        Route::get('/{salePlan}/edit', 'edit')->name('edit');
        Route::put('/{salePlan}', 'update')->name('update');
        Route::put('/{salePlan}/details', 'details')->name('details');
    });
});
