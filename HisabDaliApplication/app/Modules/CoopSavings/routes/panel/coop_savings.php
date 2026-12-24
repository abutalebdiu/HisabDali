<?php

// M49.02 Savings of the members of an association (/panel/coop_savings, names panel.coop_savings.*). Loaded by routes/panel.php inside its group. Only while M49 is on. Added by hand (batch 30).

use App\Modules\CoopSavings\Controllers\BackController;
use App\Modules\CoopSavings\Controllers\DuesController;
use App\Modules\CoopSavings\Controllers\MemberSavingController;
use App\Modules\CoopSavings\Controllers\RateController;
use App\Modules\CoopSavings\Controllers\SavingReportController;
use App\Modules\CoopSavings\Controllers\SheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('coop_savings')->name('coop_savings.')->middleware('module:M49')->whereUuid(['party', 'sheet', 'row', 'back'])->group(function () {
    Route::middleware('permission:community.association.saving.view')->group(function () {
        Route::get('/', [SheetController::class, 'index'])->name('index');
        Route::get('/print', [SheetController::class, 'paper'])->name('print');
        Route::get('/sheets', [SheetController::class, 'sheets'])->name('sheets');
        Route::get('/sheets/{sheet}', [SheetController::class, 'show'])->name('sheet');
        Route::get('/rows/{row}/receipt', [SheetController::class, 'receipt'])->name('receipt');
        Route::get('/member/{party}', [MemberSavingController::class, 'show'])->name('member');
        Route::get('/member/{party}/print', [MemberSavingController::class, 'paper'])->name('member.print');
        Route::get('/dues', [DuesController::class, 'index'])->name('dues');
        Route::get('/backs', [BackController::class, 'index'])->name('backs');
        Route::get('/backs/{back}/slip', [BackController::class, 'slip'])->name('backs.slip');
        Route::get('/report', [SavingReportController::class, 'report'])->name('report');
    });

    Route::post('/', [SheetController::class, 'store'])->middleware('permission:community.association.saving.record')->name('store');

    Route::middleware('permission:community.association.saving.manage')->group(function () {
        Route::post('/sheets/{sheet}/undo', [SheetController::class, 'undoAll'])->name('sheet.undo');
        Route::post('/rows/{row}/undo', [SheetController::class, 'undo'])->name('row.undo');
        Route::post('/member/{party}/rate', [MemberSavingController::class, 'rate'])->name('member.rate');
        Route::post('/member/{party}/stop', [MemberSavingController::class, 'stop'])->name('member.stop');
        Route::post('/member/{party}/let_off', [MemberSavingController::class, 'letOff'])->name('member.let_off');
        Route::get('/member/{party}/back', [MemberSavingController::class, 'back'])->name('back');
        Route::post('/member/{party}/back', [MemberSavingController::class, 'storeBack'])->name('back.store');
        Route::post('/backs/{back}/approve', [BackController::class, 'approve'])->name('backs.approve');
        Route::post('/backs/{back}/refuse', [BackController::class, 'refuse'])->name('backs.refuse');
        Route::post('/backs/{back}/undo', [BackController::class, 'undo'])->name('backs.undo');
        Route::post('/dues/sms', [DuesController::class, 'sms'])->name('dues.sms');
        Route::get('/rates', [RateController::class, 'index'])->name('rates');
        Route::post('/rates', [RateController::class, 'store'])->name('rates.store');
        Route::get('/holiday', [RateController::class, 'holiday'])->name('holiday');
        Route::post('/holiday', [RateController::class, 'storeHoliday'])->name('holiday.store');
        Route::get('/old', [RateController::class, 'old'])->name('old');
        Route::post('/old', [RateController::class, 'storeOld'])->name('old.store');
        Route::get('/settings', [RateController::class, 'settings'])->name('settings');
        Route::put('/settings', [RateController::class, 'updateSettings'])->name('settings.update');
    });
});
