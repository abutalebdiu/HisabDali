<?php

// M22.04 What is told about online orders, how and in which words. Added by hand (batch 15). Loaded by routes/admin.php
// inside its group: route names admin.order_messages.*.

use App\Modules\OrderMessages\Controllers\OrderMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('order_messages')->name('order_messages.')->controller(OrderMessageController::class)
    ->where(['side' => 'buyer|seller', 'notice' => '[a-z_]+(\.[a-z_]+)?'])->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:admin.order_message.view');
        Route::get('/{side}/{notice}', 'edit')->name('edit')->middleware('permission:admin.order_message.view');
        Route::middleware('permission:admin.order_message.update')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::put('/{side}/{notice}', 'words')->name('words');
            Route::delete('/{side}/{notice}', 'reset')->name('reset');
        });
    });
