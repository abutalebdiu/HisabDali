<?php

// M02.05 The business's own audit log (web PG-W21 → অডিট লগ): Owner and
// Manager (core.business.audit_log.view, SRS M02.05 §7).
// Loaded by routes/panel.php: URL /panel/audit-log, route names panel.audit_log.*.

use App\Modules\AuditLog\Controllers\BusinessAuditLogController;
use Illuminate\Support\Facades\Route;

Route::controller(BusinessAuditLogController::class)->prefix('audit-log')->name('audit_log.')
    ->middleware('permission:core.business.audit_log.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{auditLog}', 'show')->whereNumber('auditLog')->name('show');
    });
