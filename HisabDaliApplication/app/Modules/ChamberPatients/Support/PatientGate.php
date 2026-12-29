<?php

namespace App\Modules\ChamberPatients\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Models\ChamberPatientGate;
use App\Support\Access\Access;
use Illuminate\Support\Facades\DB;

/**
 * M76.01 May a chamber keep the name and mobile of a patient? The plan
 * (Audit A-04) says a lawyer has to look first, so the answer is no for
 * everybody until a super admin has written the opinion down on
 * /admin/chamber_patients (PatientGates). Asked by every step that writes or
 * shows a name, not only by the pages. Taking names off never asks. Nothing
 * is remembered between two questions. Added by hand (batch 44).
 */
final class PatientGate
{
    public static function open(Business $b): bool
    {
        return self::of($b) !== null;
    }

    /** What the opinion allows this chamber, or null while it is shut. */
    public static function of(Business $b): ?ChamberPatientGate
    {
        return in_array('M76', $b->enabledModules(), true) ? self::row() : null;
    }

    /** May whoever looks at this page see names: the gate is open and he has the key. */
    public static function names(Business $b): bool
    {
        return Access::allows('health.chamber.patient.view') && self::open($b);
    }

    /** May he write names? */
    public static function writes(Business $b): bool
    {
        return Access::allows('health.chamber.patient.manage') && self::names($b);
    }

    /** @throws ChamberException shut */
    public static function assertOpen(Business $b): ChamberPatientGate
    {
        return self::of($b) ?? throw new ChamberException('shut', [], 'form', 'chamber_patients');
    }

    /** For how many months after the last visit a name is kept: also while it is shut the names that are there go on their day. Null: it was never open. */
    public static function months(): ?int
    {
        return ChamberPatientGate::query()->orderByRaw('shut_at is not null')->orderByDesc('shut_at')->value('keep_months');
    }

    /** Inside a transaction the row is held until it ends, so shutting waits for a name that is being written, and one that begins later sees it shut. */
    public static function row(): ?ChamberPatientGate
    {
        return ChamberPatientGate::query()->notShut()->when(DB::transactionLevel() > 0, fn ($q) => $q->sharedLock())->first();
    }
}
