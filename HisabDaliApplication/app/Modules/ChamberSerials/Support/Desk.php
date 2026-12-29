<?php

namespace App\Modules\ChamberSerials\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\CommunityPeople\Support\People;
use Illuminate\Support\Facades\DB;

/**
 * M76.01 The one small form of the desk: a serial, and with it the patient
 * when names may be kept and he agreed. Somebody of the same mobile and name
 * is the same patient; for another name on that mobile (a family) the desk
 * says who it is. All or nothing. Added by hand (batch 44).
 */
final class Desk
{
    /**
     * @param  array{person?: array<string, mixed>, day: string, sitting?: ?string, place?: ?string, kind: string, patient?: ?string, by_phone?: bool, sure?: bool, form_key?: ?string}  $data
     *
     * @throws ChamberException as Serials::give() and Patients::add(); family (choose)
     */
    public static function give(Business $business, array $data, string $userId): ChamberSerial
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            ChamberSettings::lock($business);
            $person = (array) ($data['person'] ?? []);
            unset($data['person']);

            // The same form once more gives the same serial and writes nothing of the patient: a yes or a name that was taken back meanwhile stays taken back.
            if (filled($data['form_key'] ?? null) && ($done = Serials::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            // Who may not see patients chooses none, also not by an id he was told.
            filled($data['patient'] ?? null) && PatientGate::open($business) && ! PatientGate::names($business) && throw new ChamberException('patient', [], 'patient', 'chamber_patients');

            if (blank($data['patient'] ?? null) && (filled($person['name'] ?? null) || filled($person['mobile'] ?? null))) {
                PatientGate::writes($business) || throw new ChamberException('shut', [], 'name', 'chamber_patients');
                $data['patient'] = self::patient($business, $person, $userId);
            }

            return Serials::give($business, $data, $userId);
        });
    }

    /** @param array<string, mixed> $person */
    private static function patient(Business $business, array $person, string $userId): string
    {
        $all = Patients::byMobile($business, $person['mobile'] ?? null);

        if ($all->isNotEmpty() && ! ($person['again'] ?? false)) {
            $same = filled($person['name'] ?? null) ? $all->filter(fn ($p) => People::flat((string) $p->name()) === People::flat((string) $person['name']))->values() : collect();
            $same->count() === 1 || throw new ChamberException('family', [], 'family');
            ($person['sms'] ?? false) && filled($person['how'] ?? null) && Patients::agree($same->first(), $person['how'], $person['given_by'] ?? null, $userId);

            return (string) $same->first()->getKey();
        }

        // form_key is that of the serial: the form sent twice finds the same patient.
        return (string) Patients::add($business, $person, $userId)->getKey();
    }
}
