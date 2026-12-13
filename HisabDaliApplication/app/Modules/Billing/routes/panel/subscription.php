<?php

// M32.10 The owner's trial and fee page. Added by hand.
// Loaded by routes/panel.php: URL /panel/subscription, route name panel.subscription.show.
// New key core.billing.subscription.view (owner only; see the batch report). The Owner holds every key.

use App\Modules\Billing\Controllers\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription.show')->middleware('permission:core.billing.subscription.view');
