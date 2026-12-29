<?php

namespace App\Modules\ChamberPatients\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Models\ChamberConsent;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M76.01 The consent of the patients: the only writer of chamber_consents.
 * Each yes and each taking back is a row of its own and is never changed;
 * the newest counts. No name is kept without "data" (law of 2026, sections 5
 * and 7; under 18 that of the guardian, 9(1)); "sms" is asked on its own.
 * The way of EduStudents\Support\Consents. Added by hand (batch 44).
 */
final class PatientConsents
{
    /** May an SMS go to these patients? The keeping of the data has to stand too. @param list<string> $ids @return array<string, bool> */
    public static function sms(Business $b, array $ids): array
    {
        $yes = fn (array $k, string $kind) => ($k[$kind] ?? null)?->given === true;

        return array_map(fn (array $k) => $yes($k, ChamberConsent::SMS) && $yes($k, ChamberConsent::DATA), self::now($b, $ids)) + array_fill_keys($ids, false);
    }

    /** The row that counts, for each patient and kind; one query for all. @param list<string> $ids @return array<string, array<string, ChamberConsent>> */
    public static function now(Business $b, array $ids): array
    {
        $out = [];

        foreach (array_chunk(array_values(array_unique($ids)), 1000) as $some) {
            foreach (ChamberConsent::query()->withoutGlobalScope('business')->selectRaw('distinct on (patient_id, kind) *')->where('business_id', $b->getKey())->whereIn('patient_id', $some)->orderBy('patient_id')->orderBy('kind')->orderByDesc('seq')->get() as $row) {
                $out[(string) $row->patient_id][$row->kind] = $row;
            }
        }

        return $out;
    }

    /** Everything written of one patient, the newest first. @return Collection<int, ChamberConsent> */
    public static function of(ChamberPatient $patient): Collection
    {
        return ChamberConsent::query()->withoutGlobalScope('business')->where('patient_id', $patient->getKey())->with('writer')->orderByDesc('seq')->get();
    }

    /** Called by Patients inside its transaction. @throws ChamberException consent, by */
    public static function write(ChamberPatient $patient, string $kind, bool $given, ?string $how, ?string $by, string $userId): void
    {
        in_array($kind, ChamberConsent::KINDS, true) || throw new \InvalidArgumentException('Unknown consent: '.$kind);
        in_array($how, ChamberConsent::HOWS, true) || throw new ChamberException('consent', [], 'how', 'chamber_patients');
        in_array($by, ChamberConsent::BY, true) || throw new ChamberException('by', [], 'given_by', 'chamber_patients');
        $version = PatientHouses::version($patient->house);
        $last = self::now(Business::query()->findOrFail($patient->business_id), [(string) $patient->getKey()])[(string) $patient->getKey()][$kind] ?? null;

        // The same answer once more (a form sent twice) is no new one.
        if ($last !== null && $last->given === $given && (! $given || $last->version === $version)) {
            return;
        }

        $row = new ChamberConsent;
        $row->forceFill(['business_id' => $patient->business_id, 'patient_id' => $patient->getKey(), 'kind' => $kind, 'given' => $given, 'day' => ChamberSettings::today(), 'how' => $how, 'given_by' => $by, 'version' => $version, 'created_by' => $userId, 'created_at' => now()])->save();
        Audit::record(PatientHouses::key($patient->house, 'consent.').($given ? 'given' : 'back'), $patient, summary: __('chamber_patients.audit.consent_'.($given ? 'given' : 'back').'_'.$kind, ['patient' => $patient->auditLabel()], 'bn'), meta: ['kind' => $kind, 'how' => $how, 'version' => $row->version], business: (string) $patient->business_id);
    }

    /** The owner's account is deleted and the chamber closed with it. Called by Patients::forget. @param list<string> $businesses */
    public static function forget(array $businesses): void
    {
        DB::select("select set_config('hisabdali.chamber_forget', 'on', true)");
        DB::table('chamber_consents')->whereIn('business_id', $businesses)->delete();
        DB::select("select set_config('hisabdali.chamber_forget', '', true)");
    }
}
