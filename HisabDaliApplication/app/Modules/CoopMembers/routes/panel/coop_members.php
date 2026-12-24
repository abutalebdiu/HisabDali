<?php

// M49.01 Members, admission fee and shares of an association (/panel/coop_members, names panel.coop_members.*). Loaded by routes/panel.php inside its
// group. Only while M49 is on. Added by hand (batch 30).

use App\Modules\CoopMembers\Controllers\CoopMemberController;
use App\Modules\CoopMembers\Controllers\RulesController;
use App\Modules\CoopMembers\Controllers\ShareController;
use Illuminate\Support\Facades\Route;

Route::prefix('coop_members')->name('coop_members.')->middleware('module:M49')->whereUuid(['party', 'voucher', 'group'])->group(function () {
    Route::middleware('permission:community.association.member.manage')->group(function () {
        Route::get('/create', [CoopMemberController::class, 'create'])->name('create');
        Route::post('/', [CoopMemberController::class, 'store'])->name('store');
        Route::get('/pick', [CoopMemberController::class, 'pick'])->name('pick');
        Route::get('/many', [CoopMemberController::class, 'many'])->name('many');
        Route::post('/many', [CoopMemberController::class, 'storeMany'])->name('many.store');
        Route::post('/numbers', [CoopMemberController::class, 'numbers'])->name('numbers');
        Route::get('/groups', [RulesController::class, 'groups'])->name('groups');
        Route::post('/groups', [RulesController::class, 'saveGroup'])->name('groups.store');
        Route::put('/groups/{group}', [RulesController::class, 'saveGroup'])->name('groups.update');
        Route::post('/groups/{group}/archive', [RulesController::class, 'archiveGroup'])->name('groups.archive');
        Route::get('/{party}/edit', [CoopMemberController::class, 'edit'])->name('edit');
        Route::put('/{party}', [CoopMemberController::class, 'update'])->name('update');
        Route::post('/{party}/end', [CoopMemberController::class, 'end'])->name('end');
        Route::post('/{party}/resume', [CoopMemberController::class, 'resume'])->name('resume');
    });

    Route::middleware('permission:community.association.share.manage')->group(function () {
        Route::get('/settings', [RulesController::class, 'edit'])->name('settings');
        Route::put('/settings', [RulesController::class, 'update'])->name('settings.update');
        Route::post('/{party}/old', [ShareController::class, 'storeOld'])->name('old.store');
        Route::get('/{party}/hand', [ShareController::class, 'hand'])->name('hand');
        Route::post('/{party}/hand', [ShareController::class, 'storeHand'])->name('hand.store');
        Route::get('/{party}/back', [ShareController::class, 'back'])->name('back');
        Route::post('/{party}/back', [ShareController::class, 'storeBack'])->name('back.store');
        Route::post('/receipts/{voucher}/undo', [ShareController::class, 'undo'])->name('receipt.undo');
    });

    Route::middleware('permission:community.association.share.record')->group(function () {
        Route::get('/{party}/take', [ShareController::class, 'take'])->name('take');
        Route::post('/{party}/take', [ShareController::class, 'storeTake'])->name('take.store');
    });

    Route::middleware('permission:community.association.member.view')->group(function () {
        Route::get('/', [CoopMemberController::class, 'index'])->name('index');
        Route::get('/print', [CoopMemberController::class, 'paper'])->name('print');
        Route::get('/shares', [ShareController::class, 'register'])->name('shares');
        Route::get('/receipts/{voucher}', [ShareController::class, 'receipt'])->name('receipt');
        Route::get('/{party}', [CoopMemberController::class, 'show'])->name('show');
        Route::get('/{party}/certificate', [ShareController::class, 'certificate'])->name('certificate');
    });
});
