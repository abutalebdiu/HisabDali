<?php

// M31.07 Form preview for PG-D13 (added by hand, batch 8).
// Loaded by routes/admin.php inside its group: URL /admin/forms/preview,
// route name admin.forms.preview, permission admin.master_data.view
// (the same viewing key as the entity type pages).

use App\Modules\Forms\Controllers\Admin\FormPreviewController;
use Illuminate\Support\Facades\Route;

Route::get('forms/preview', FormPreviewController::class)
    ->middleware('permission:admin.master_data.view')
    ->name('forms.preview');
