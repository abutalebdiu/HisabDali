<?php

namespace App\Modules\DiagPatients\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\PatientHouses;
use App\Modules\ChamberPatients\Support\Patients;
use Illuminate\Support\Collection;

/**
 * M77.02 The patient of a bill: DiagBills asks here and nowhere else. A name
 * is only for who has patient.view while the gate of the centres is open;
 * everybody else sees "বিল ১২৩". Added by hand (batch 45).
 */
final class BillPatients
{
    /** What the search on the form of a bill found, for the next page: ids only. */
    public const FOUND = 'diag_found';

    private const HOUSE = PatientHouses::DIAGNOSTIC;

    /** May whoever looks at this page see names? */
    public static function names(Business $b): bool
    {
        return PatientGate::names($b, self::HOUSE);
    }

    /** For a bill that is written on $day, inside its transaction: a patient of this centre whose name may be kept; the months of keeping count from that day. Null for no patient. @throws ChamberException shut, patient */
    public static function forBill(Business $b, ?string $id, string $day): ?ChamberPatient
    {
        $patient = Patients::forSerial($b, $id, self::HOUSE);
        $patient === null || Patients::visited((string) $patient->getKey(), $day);

        return $patient;
    }

    /** The name for one bill, or null: no patient, taken off, no key or the gate is shut. */
    public static function name(Business $b, ?string $patientId): ?string
    {
        return $patientId === null || ! self::names($b) ? null : Patients::find($b, $patientId, self::HOUSE)?->name();
    }

    /** For a list of bills, one query: patient id => name; empty for who may not see. @param iterable<?string> $ids @return array<string, string> */
    public static function namesOf(Business $b, iterable $ids): array
    {
        $ids = collect($ids)->filter()->unique()->values()->all();

        return $ids === [] || ! self::names($b) ? [] : Patients::query($b, self::HOUSE)->whereIn('id', $ids)->whereNull('wiped_at')->get()->mapWithKeys(fn (ChamberPatient $p) => [(string) $p->getKey() => (string) $p->name()])->all();
    }

    /**
     * For the form of a bill: whether the gate is open, whether names may be seen and written, who is chosen and who was found.
     *
     * @return array{open: bool, names: bool, writes: bool, chosen: ?ChamberPatient, found: ?Collection<int, ChamberPatient>} found: null = nothing was searched
     */
    public static function form(Business $b, ?string $chosen): array
    {
        $names = self::names($b);
        $found = $names ? session(self::FOUND) : null;
        $row = $names ? Patients::find($b, $chosen, self::HOUSE) : null;

        return [
            'open' => PatientGate::open($b, self::HOUSE), 'names' => $names, 'writes' => PatientGate::writes($b, self::HOUSE), 'chosen' => $row?->isWiped() ? null : $row,
            'found' => is_array($found) ? Patients::query($b, self::HOUSE)->whereIn('id', $found)->whereNull('wiped_at')->orderByDesc('last_on')->orderBy('number')->get() : null,
        ];
    }
}
