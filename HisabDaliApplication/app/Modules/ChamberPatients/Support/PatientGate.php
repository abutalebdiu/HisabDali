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
 * is remembered between two questions. Batch 45: a diagnostic centre (M77)
 * has an opinion of its own; without $house it is that of the page or of the
 * module of the business (PatientHouses). Added by hand (batch 44).
 */
final class PatientGate
{
    public static function open(Business $b, ?string $house = null): bool
    {
        return self::of($b, $house) !== null;
    }

    /** What the opinion allows this chamber or centre, or null while it is shut. */
    public static function of(Business $b, ?string $house = null): ?ChamberPatientGate
    {
        $house ??= PatientHouses::of($b);

        return $house !== null && PatientHouses::has($b, $house) ? self::row($house) : null;
    }

    /** May whoever looks at this page see names: the gate is open and he has the key. */
    public static function names(Business $b, ?string $house = null): bool
    {
        $house ??= PatientHouses::of($b);

        return $house !== null && Access::allows(PatientHouses::key($house, 'patient.view')) && self::open($b, $house);
    }

    /** May he write names? */
    public static function writes(Business $b, ?string $house = null): bool
    {
        $house ??= PatientHouses::of($b);

        return $house !== null && Access::allows(PatientHouses::key($house, 'patient.manage')) && self::names($b, $house);
    }

    /** @throws ChamberException shut */
    public static function assertOpen(Business $b, ?string $house = null): ChamberPatientGate
    {
        return self::of($b, $house) ?? throw new ChamberException('shut', [], 'form', ($house ?? PatientHouses::of($b)) === PatientHouses::DIAGNOSTIC ? 'diag_patients' : 'chamber_patients');
    }

    /** For how many months after the last visit a name is kept: also while it is shut the names that are there go on their day. Null: it was never open. */
    public static function months(string $house = PatientHouses::CHAMBER): ?int
    {
        return ChamberPatientGate::query()->where('house', $house)->orderByRaw('shut_at is not null')->orderByDesc('shut_at')->value('keep_months');
    }

    /** Inside a transaction the row is held until it ends, so shutting waits for a name that is being written, and one that begins later sees it shut. */
    public static function row(string $house = PatientHouses::CHAMBER): ?ChamberPatientGate
    {
        return ChamberPatientGate::query()->notShut()->where('house', $house)->when(DB::transactionLevel() > 0, fn ($q) => $q->sharedLock())->first();
    }
}
