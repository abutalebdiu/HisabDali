<?php

// A wish for a service that nobody can be booked for yet: it reaches HisabDali's admins. Added by hand (batch 20).

use App\Http\Controllers\Site\ServiceController;
use Illuminate\Support\Facades\Route;

Route::post('/services/ask', [ServiceController::class, 'ask'])->name('services.ask')->middleware('throttle:10,1,services');
