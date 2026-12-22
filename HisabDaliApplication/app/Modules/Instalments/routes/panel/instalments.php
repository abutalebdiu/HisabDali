<?php

// M13.10 Instalments. URL /panel/instalments, route names panel.instalments.*. Loaded by routes/panel.php inside its group. Added by hand (batch 21).

use App\Modules\Instalments\Controllers\InstalmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('instalments')->name('instalments.')->group(function () {
    Route::get('/', [InstalmentController::class, 'index'])->name('index')->middleware('permission:core.ledger.instalment.view');
    Route::get('/print', [InstalmentController::class, 'print'])->name('print')->middleware('permission:core.ledger.instalment.view');
    Route::get('/create', [InstalmentController::class, 'create'])->name('create')->middleware('permission:core.ledger.instalment.create');
    Route::post('/', [InstalmentController::class, 'store'])->name('store')->middleware('permission:core.ledger.instalment.create');
    Route::get('/{plan}', [InstalmentController::class, 'show'])->name('show')->middleware('permission:core.ledger.instalment.view');
    Route::get('/{plan}/print', [InstalmentController::class, 'printPlan'])->name('print_plan')->middleware('permission:core.ledger.instalment.view');
    Route::post('/{plan}/pay', [InstalmentController::class, 'pay'])->name('pay')->middleware('permission:core.ledger.instalment.pay');
    Route::post('/{plan}/settle', [InstalmentController::class, 'settle'])->name('settle')->middleware('permission:core.ledger.instalment.pay');
    Route::get('/{plan}/change', [InstalmentController::class, 'terms'])->name('change')->middleware('permission:core.ledger.instalment.update');
    Route::post('/{plan}/change', [InstalmentController::class, 'change'])->name('change.save')->middleware('permission:core.ledger.instalment.update');
    Route::post('/{plan}/reverse', [InstalmentController::class, 'reverse'])->name('reverse')->middleware('permission:core.ledger.instalment.reverse');
    Route::post('/{plan}/cancel', [InstalmentController::class, 'cancel'])->name('cancel')->middleware('permission:core.ledger.instalment.reverse');
});
