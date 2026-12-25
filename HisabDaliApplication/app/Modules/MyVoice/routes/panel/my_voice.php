<?php

// M56.05 Writing by speaking (/panel/my_voice, names panel.my_voice.*). Loaded by routes/panel.php inside its group. Only while M56 is on. Written by hand (batch 34).

use App\Modules\MyVoice\Controllers\MyVoiceController;
use Illuminate\Support\Facades\Route;

Route::prefix('my_voice')->name('my_voice.')->middleware(['module:M56', 'permission:home.assistant.voice.use'])->controller(MyVoiceController::class)->group(function () {
    Route::get('/', 'create')->name('create');
    Route::post('/', 'store')->name('store')->middleware('throttle:'.(int) config('hisabdali.my_voice.per_minute', 30).',1');
    Route::get('/check', 'check')->name('check');
    Route::post('/confirm', 'confirm')->name('confirm');
    Route::post('/discard', 'discard')->name('discard');
    Route::post('/mic', 'mic')->name('mic');
    Route::post('/ai', 'ai')->name('ai')->middleware('throttle:10,1');
});
