<?php

// M81.16 The discount of a provider for members. Added by hand (batch 48). Loaded by routes/panel.php inside its group: PUT /panel/service_prices/members.

use App\Modules\ServiceMembers\Controllers\MemberDiscountController;
use Illuminate\Support\Facades\Route;

Route::put('/service_prices/members', [MemberDiscountController::class, 'update'])->name('service_prices.members')->middleware(['module:M81', 'permission:commerce.service.plan.manage']);
