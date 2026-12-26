<?php

// M63.03 Things taken in for repair (/panel/repairs) and the work of the technician (/panel/repair_work: no price, no customer). Added by hand (batch 38). Loaded by routes/panel.php inside its group. Only while M63 is on.

use App\Modules\Repairs\Controllers\RepairController;
use App\Modules\Repairs\Controllers\RepairWorkController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:M63')->whereUuid(['repairTicket', 'repairPart', 'repairBill'])->group(function () {
    Route::prefix('repairs')->name('repairs.')->middleware('permission:commerce.phone_shop.repair.view')->group(function () {
        Route::get('/', [RepairController::class, 'index'])->name('index');
        Route::get('/report', [RepairController::class, 'report'])->name('report');
        Route::get('/receipt/{repairBill}', [RepairController::class, 'receipt'])->name('receipt');

        Route::middleware('permission:commerce.phone_shop.repair.create')->group(function () {
            Route::get('/create', [RepairController::class, 'create'])->name('create');
            Route::post('/', [RepairController::class, 'store'])->name('store');
            Route::get('/{repairTicket}/edit', [RepairController::class, 'edit'])->name('edit');
            Route::put('/{repairTicket}', [RepairController::class, 'update'])->name('update');
            Route::post('/{repairTicket}/price', [RepairController::class, 'price'])->name('price');
            Route::post('/{repairTicket}/yes', [RepairController::class, 'yes'])->name('yes');
            Route::post('/{repairTicket}/pay', [RepairController::class, 'pay'])->name('pay');
            Route::post('/{repairTicket}/told', [RepairController::class, 'told'])->name('told');
            Route::get('/{repairTicket}/give', [RepairController::class, 'give'])->name('give');
            Route::post('/{repairTicket}/give', [RepairController::class, 'handBack'])->name('give.save');
        });

        Route::middleware('permission:commerce.phone_shop.repair.manage')->group(function () {
            Route::get('/settings', [RepairController::class, 'settings'])->name('settings');
            Route::put('/settings', [RepairController::class, 'saveSettings'])->name('settings.save');
            Route::get('/{repairTicket}/cancel', [RepairController::class, 'cancelForm'])->name('cancel');
            Route::post('/{repairTicket}/cancel', [RepairController::class, 'cancel'])->name('cancel.save');
            Route::post('/{repairTicket}/settle', [RepairController::class, 'settle'])->name('settle');
            Route::post('/undo/{repairBill}', [RepairController::class, 'undo'])->name('undo');
        });

        Route::get('/{repairTicket}', [RepairController::class, 'show'])->name('show');
        Route::get('/{repairTicket}/slip', [RepairController::class, 'slip'])->name('slip');
        Route::get('/{repairTicket}/tag', [RepairController::class, 'tag'])->name('tag');
    });

    Route::prefix('repair_work')->name('repair_work.')->middleware('permission:commerce.phone_shop.repair.work')->group(function () {
        Route::get('/', [RepairWorkController::class, 'index'])->name('index');
        Route::get('/{repairTicket}', [RepairWorkController::class, 'show'])->name('show');
        Route::post('/{repairTicket}/step', [RepairWorkController::class, 'step'])->name('step');
        Route::post('/{repairTicket}/back', [RepairWorkController::class, 'back'])->name('back');
        Route::post('/{repairTicket}/fail', [RepairWorkController::class, 'fail'])->name('fail');
        Route::post('/{repairTicket}/note', [RepairWorkController::class, 'note'])->name('note');
        Route::post('/{repairTicket}/parts', [RepairWorkController::class, 'part'])->name('part');
        Route::delete('/parts/{repairPart}', [RepairWorkController::class, 'dropPart'])->name('part.drop');
    });
});
