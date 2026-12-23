<?php

namespace App\Modules\ServiceCatalog\Controllers;

use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** M81.01 What the lists of services share: every change is in the audit log, and what is in use is switched off, not deleted. Added by hand (batch 22). */
trait KeepsServices
{
    /** @param string $what created, updated or deleted */
    private function note(string $what, Model $row): void
    {
        Audit::record('platform.'.$row->getTable().'.'.$what, $row, summary: __('service_catalog.audit.'.$what, ['name' => $row->auditLabel()], 'bn'),
            changes: $what === 'updated' ? Audit::diff($row) : [], meta: array_filter(['slug' => $row->slug]), business: false);
    }

    private function stays(Model $row): RedirectResponse
    {
        return back()->with('error', __('service_catalog.errors.in_use', ['name' => $row->label()]));
    }
}
