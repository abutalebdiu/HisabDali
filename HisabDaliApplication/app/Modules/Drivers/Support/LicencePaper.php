<?php

namespace App\Modules\Drivers\Support;

use App\Models\Document;
use App\Modules\Drivers\Models\Driver;
use App\Support\Audit\Audit;

/**
 * M37.02 The last day of a driver's licence as a paper of M34 (type
 * driving_license, owner the party), so the reminders of ExpiryReminders
 * and the page of ending papers know it. The row has no file and only the
 * last 4 of the number: the pictures stay with the driver, behind
 * transport.vehicle.driver.kyc. When the paper is changed or renewed on the
 * Documents pages the driver follows (follow()). Added by hand (batch 21).
 */
final class LicencePaper
{
    public const KIND = 'driving_license';

    /** Shown instead of a file type; there is no file. */
    public const MIME = 'application/x-no-file';

    /** Inside the transaction that saved the driver. */
    public static function write(Driver $driver): void
    {
        $paper = $driver->licence_document_id === null ? null : Document::query()->withoutGlobalScope('business')->current()->find($driver->licence_document_id);

        if ($driver->licence_ends_on === null) {
            if ($paper !== null) {
                $paper->forceFill(['status' => Document::ARCHIVED, 'archived_at' => now()])->save();
                $driver->forceFill(['licence_document_id' => null])->save();
            }

            return;
        }

        $new = $paper === null;
        $paper ??= (new Document)->forceFill(['business_id' => $driver->business_id, 'documentable_type' => 'party', 'documentable_id' => $driver->party_id, 'kind' => self::KIND, 'file_path' => '', 'mime' => self::MIME, 'size_bytes' => 0, 'created_by' => auth()->id()]);
        $before = $paper->expires_on?->toDateString();
        $paper->forceFill(['expires_on' => $driver->licence_ends_on->toDateString(), 'expiry_watch' => ! $driver->isLeft()]);

        // A renewed paper with a file of its own keeps the number that was written there.
        if ($paper->file_path === '') {
            $paper->number = $driver->licence_last4 === null ? null : '••••'.$driver->licence_last4;
        }

        if ($paper->taken_on !== null && $paper->taken_on->gt($driver->licence_ends_on)) {
            $paper->taken_on = null;
        }

        $paper->save();

        if ($new) {
            $driver->forceFill(['licence_document_id' => $paper->getKey()])->save();
        }

        if ($new || $before !== $paper->expires_on->toDateString()) {
            Audit::record('core.document.document.'.($new ? 'created' : 'updated'), $paper, summary: __('drivers.audit.licence_paper', ['name' => $driver->displayName()], 'bn'), changes: ['expires_on' => [$before, $paper->expires_on->toDateString()]], business: (string) $driver->business_id);
        }
    }

    /** Called after a paper was changed or renewed on the Documents pages. */
    public static function follow(Document $paper): void
    {
        if ($paper->kind !== self::KIND || $paper->documentable_type !== 'party') {
            return;
        }

        $driver = Driver::query()->withoutGlobalScope('business')->where('business_id', $paper->business_id)->where('party_id', $paper->documentable_id)
            ->whereIn('licence_document_id', array_filter([$paper->getKey(), $paper->renews_id]))->with('party')->first();

        if ($driver === null || $paper->expires_on === null) {
            return;
        }

        $driver->forceFill(['licence_ends_on' => $paper->expires_on->toDateString(), 'licence_document_id' => $paper->getKey()]);

        if ($driver->isDirty()) {
            $driver->save();
            Audit::record('transport.driver.updated', $driver, summary: __('drivers.audit.updated', ['name' => $driver->displayName()], 'bn'), changes: Audit::diff($driver), business: (string) $driver->business_id);
        }
    }
}
