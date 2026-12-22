<?php

namespace App\Modules\Classifieds\Controllers;

use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** M80.01 What the lists behind the ad form share: every change is in the audit log, and what ads use is switched off, not deleted. Added by hand (batch 19). */
trait KeepsAdLists
{
    /** @param string $what created, updated or deleted */
    private function note(string $what, Model $row): void
    {
        Audit::record('platform.'.$row->getTable().'.'.$what, $row, summary: __('classifieds.audit.setup_'.$what, ['name' => $row->auditLabel()], 'bn'),
            changes: $what === 'updated' ? Audit::diff($row) : [], business: false);
    }

    private function stays(Model $row): RedirectResponse
    {
        return back()->with('error', __('classifieds.setup.in_use', ['name' => $row->auditLabel()]));
    }

    /** An id from the address, or nothing. */
    private function idFrom(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $value) === 1 ? $value : null;
    }
}
