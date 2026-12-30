<?php

namespace App\Modules\ChamberPatients\Support;

use App\Models\Business;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\ChamberPatients\Models\ChamberConsent;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\SerialSms;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\DiagReady\Support\PaperSms;
use App\Support\Audit\Audit;
use App\Support\Security\SensitiveData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M76.01 The only writer of chamber_patients. A name is only written and read
 * while the gate is open (PatientGate) and only with the consent of the
 * patient; taking it off always works: by hand, when the consent is taken
 * back, and by itself after the months of the gate (wipeOld, daily). The
 * change log holds the number, never a name or mobile. Batch 45: the patients of a
 * diagnostic centre too, each house (PatientHouses) apart from the other.
 * Added by hand (batch 44).
 */
final class Patients
{
    /** Those of one house; without $house that of the page or of the module. @return Builder<ChamberPatient> */
    public static function query(Business $b, ?string $house = null): Builder
    {
        return self::all($b)->where('chamber_patients.house', $house ?? PatientHouses::of($b) ?? PatientHouses::CHAMBER);
    }

    /** @return Builder<ChamberPatient> */
    private static function all(Business $b): Builder
    {
        return ChamberPatient::query()->withoutGlobalScope('business')->where('chamber_patients.business_id', $b->getKey());
    }

    public static function find(Business $b, ?string $id, ?string $house = null): ?ChamberPatient
    {
        return $id !== null && Str::isUuid($id) ? self::query($b, $house)->find($id) : null;
    }

    /** Everybody with this mobile, those who came last first: often a whole family. @return Collection<int, ChamberPatient> */
    public static function byMobile(Business $b, ?string $mobile): Collection
    {
        $hash = Mobile::normalize($mobile) === null ? null : SensitiveData::lookupHash('mobile', Mobile::normalize($mobile));

        return $hash === null || ! PatientGate::open($b) ? collect() : self::query($b)->where('mobile_hash', $hash)->whereNull('wiped_at')->orderByDesc('last_on')->orderBy('number')->limit((int) ChamberSettings::get('found_max'))->get();
    }

    /** By a mobile, a number ("১২") or a part of the name. Names are encrypted, so they are read one by one, those of the last time first. @return Collection<int, ChamberPatient> */
    public static function search(Business $b, string $words): Collection
    {
        $words = trim($words);
        $digits = ChamberSettings::num($words, 'en');

        if ($words === '' || ! PatientGate::open($b)) {
            return collect();
        }

        if (Mobile::normalize($digits) !== null) {
            return self::byMobile($b, $digits);
        }

        if (preg_match('/^\d{1,7}$/', $digits) === 1) {
            return self::query($b)->where('number', (int) $digits)->whereNull('wiped_at')->get();
        }

        $part = People::flat($words);
        [$out, $max] = [collect(), (int) ChamberSettings::get('found_max')];

        if ($part === '') {
            return $out;
        }

        foreach (self::query($b)->whereNull('wiped_at')->orderByDesc('last_on')->orderBy('number')->limit((int) ChamberSettings::get('search_max'))->cursor() as $p) {
            if (str_contains(People::flat((string) $p->name()), $part) && $out->push($p)->count() >= $max) {
                break;
            }
        }

        return $out;
    }

    /**
     * A patient is written down. A form sent twice (form_key) does it once.
     *
     * @param  array{name?: ?string, mobile?: ?string, how?: ?string, given_by?: ?string, sms?: bool, again?: bool, form_key?: ?string}  $data  how, given_by: the consent; sms: also to SMS; again: another person of the same name and mobile
     *
     * @throws ChamberException shut, name, mobile, sms_mobile, consent, by, known (asks)
     */
    public static function add(Business $b, array $data, string $userId): ChamberPatient
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            ChamberSettings::lock($b);
            $house = PatientHouses::of($b);
            PatientGate::assertOpen($b, $house);
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = self::all($b)->where('form_key', $key)->first()) !== null) {
                return $done;
            }

            [$name, $mobile] = self::words($data);
            $sms = (bool) ($data['sms'] ?? false);
            $sms && $mobile === null && throw self::no('sms_mobile', [], 'mobile');
            $twin = ($data['again'] ?? false) ? null : self::twin($b, $name, $mobile);
            $twin !== null && throw new ChamberException('known', ['n' => ChamberSettings::num($twin->number)], 'again', PatientHouses::get($house)['words'], true);
            $patient = new ChamberPatient;
            $patient->forceFill(['business_id' => $b->getKey(), 'house' => $house, 'number' => 1 + (int) self::all($b)->max('number'), 'last_on' => ChamberSettings::today(), 'form_key' => $key, 'created_by' => $userId]);
            self::put($patient, $name, $mobile);
            PatientConsents::write($patient, ChamberConsent::DATA, true, $data['how'] ?? null, $data['given_by'] ?? null, $userId);
            $sms && PatientConsents::write($patient, ChamberConsent::SMS, true, $data['how'] ?? null, $data['given_by'] ?? null, $userId);
            self::log('added', $patient);

            return $patient;
        });
    }

    /** Name or mobile put right. @param array{name?: ?string, mobile?: ?string} $data @throws ChamberException shut, wiped, name, mobile */
    public static function change(ChamberPatient $given, array $data): ChamberPatient
    {
        return DB::transaction(function () use ($given, $data) {
            [$b, $patient] = self::fresh($given);
            PatientGate::assertOpen($b, $patient->house);
            $patient->isWiped() && throw self::no('wiped');
            $was = [$patient->name(), $patient->mobile()];
            $new = self::words($data + ['name' => $was[0], 'mobile' => $was[1]]);

            if ($new !== $was) {
                self::put($patient, ...$new);
                self::log('changed', $patient, ['fields' => array_values(array_filter([$new[0] !== $was[0] ? 'name' : null, $new[1] !== $was[1] ? 'mobile' : null]))]);
            }

            return $patient;
        });
    }

    /** A yes to SMS, given later. @throws ChamberException shut, wiped, sms_mobile, consent, by */
    public static function agree(ChamberPatient $given, ?string $how, ?string $by, string $userId): ChamberPatient
    {
        return DB::transaction(function () use ($given, $how, $by, $userId) {
            [$b, $patient] = self::fresh($given);
            PatientGate::assertOpen($b, $patient->house);
            $patient->isWiped() && throw self::no('wiped');
            $patient->mobile() === null && throw self::no('sms_mobile', [], 'mobile');
            PatientConsents::write($patient, ChamberConsent::DATA, true, $how, $by, $userId);
            PatientConsents::write($patient, ChamberConsent::SMS, true, $how, $by, $userId);

            return $patient;
        });
    }

    /** A consent is taken back (section 13(1)): of SMS, or of everything, and then the name goes at once. Works while the gate is shut too. */
    public static function refuse(ChamberPatient $given, string $kind, ?string $how, ?string $by, string $userId): ChamberPatient
    {
        return DB::transaction(function () use ($given, $kind, $how, $by, $userId) {
            [, $patient] = self::fresh($given);
            PatientConsents::write($patient, ChamberConsent::SMS, false, $how, $by, $userId);

            if ($kind !== ChamberConsent::DATA) {
                return $patient;
            }

            PatientConsents::write($patient, ChamberConsent::DATA, false, $how, $by, $userId);

            return self::wipe($patient, 'consent');
        });
    }

    /** Name and mobile are taken off for good; number, serials, bills and money stay. @param string $why consent | asked | old */
    public static function wipe(ChamberPatient $given, string $why): ChamberPatient
    {
        return DB::transaction(function () use ($given, $why) {
            [, $patient] = self::fresh($given);

            if (! $patient->isWiped()) {
                // The key of the form stays: the same form sent once more must not write the name again.
                $patient->forceFill(['data' => null, 'mobile_hash' => null, 'wiped_at' => now()])->save();
                SerialSms::unlink((string) $patient->getKey());
                PaperSms::unlink((string) $patient->getKey());
                self::log('wiped', $patient, ['why' => $why]);
            }

            return $patient;
        });
    }

    /** All names of a chamber or centre at once. @return int how many */
    public static function wipeAll(Business $b): int
    {
        $n = 0;

        foreach (self::query($b)->whereNull('wiped_at')->orderBy('number')->pluck('id') as $id) {
            $n += self::wipe(self::query($b)->findOrFail($id), 'asked')->isWiped() ? 1 : 0;
        }

        return $n;
    }

    /** Daily: names whose last visit is longer ago than the gate allows, unless he has a serial ahead or papers of a bill still wait for him. @return int how many */
    public static function wipeOld(): int
    {
        return array_sum(array_map(self::wipeOldOf(...), PatientHouses::keys()));
    }

    private static function wipeOldOf(string $house): int
    {
        $months = PatientGate::months($house);

        if ($months === null) {
            return 0;
        }

        $today = ChamberSettings::today();
        $ids = \App\Support\Privacy\Retention::free(ChamberPatient::query()->withoutGlobalScope('business'), 'mobile_numbers', 'business_id')->where('house', $house)->whereNull('wiped_at')->where('last_on', '<', CarbonImmutable::parse($today)->subMonthsNoOverflow($months)->toDateString())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('chamber_serials as s')->whereColumn('s.patient_id', 'chamber_patients.id')->where('s.day', '>=', $today)->whereIn('s.state', ChamberSerial::OPEN))
            ->when($house === PatientHouses::DIAGNOSTIC, fn ($q) => $q->whereNotExists(fn ($w) => $w->selectRaw('1')->from('diag_bills as d')->join('diag_bill_lines as l', 'l.bill_id', '=', 'd.id')->whereColumn('d.patient_id', 'chamber_patients.id')->where('d.state', 'open')->where('l.state', 'on')->whereNull('l.handed_at')))
            ->pluck('id');

        foreach ($ids as $id) {
            $patient = ChamberPatient::query()->withoutGlobalScope('business')->find($id);
            $patient === null || self::wipe($patient, 'old');
        }

        return $ids->count();
    }

    /** Called by Serials and by the bills of a centre inside their transaction: he was here on that day. */
    public static function visited(string $id, string $day): void
    {
        ChamberPatient::query()->withoutGlobalScope('business')->whereKey($id)->whereNull('wiped_at')->where('last_on', '<', $day)->update(['last_on' => $day, 'updated_at' => now()]);
    }

    /** For a serial, or a bill of a centre: this patient of this chamber or centre, and his name may be kept. Null for no patient. @throws ChamberException shut, patient */
    public static function forSerial(Business $b, ?string $id, ?string $house = null): ?ChamberPatient
    {
        if (blank($id)) {
            return null;
        }

        PatientGate::assertOpen($b, $house);
        $patient = self::find($b, $id, $house);
        $patient !== null && ! $patient->isWiped() && (PatientConsents::now($b, [(string) $patient->getKey()])[(string) $patient->getKey()][ChamberConsent::DATA] ?? null)?->given === true || throw self::no('patient', [], 'patient');

        return $patient;
    }

    /** The same name and the same mobile. */
    public static function twin(Business $b, string $name, ?string $mobile): ?ChamberPatient
    {
        return $mobile === null ? null : self::byMobile($b, $mobile)->first(fn (ChamberPatient $p) => People::flat((string) $p->name()) === People::flat($name));
    }

    /** M01.05: the owner's account is deleted and the chamber closed with it: names and consents go. */
    public static function forget(string $userId): void
    {
        DB::transaction(function () use ($userId) {
            $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->pluck('id')->all();
            PatientConsents::forget($closed);
            DB::table('chamber_patients')->whereIn('business_id', $closed)->delete();
        });
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array{0: string, 1: ?string} @throws ChamberException name, mobile */
    private static function words(array $data): array
    {
        $name = mb_substr(Str::squish((string) ($data['name'] ?? '')), 0, (int) ChamberSettings::get('name_max'));
        $name === '' && throw self::no('name', [], 'name');
        $mobile = blank($data['mobile'] ?? null) ? null : (Mobile::normalize((string) $data['mobile']) ?? throw self::no('mobile', [], 'mobile'));

        return [$name, $mobile];
    }

    private static function put(ChamberPatient $patient, string $name, ?string $mobile): void
    {
        $patient->setAttribute('data', (string) json_encode(['name' => $name, 'mobile' => $mobile], JSON_UNESCAPED_UNICODE));
        $patient->forceFill(['mobile_hash' => $mobile === null ? null : SensitiveData::lookupHash('mobile', $mobile)])->save();
    }

    /** @return array{0: Business, 1: ChamberPatient} */
    private static function fresh(ChamberPatient $given): array
    {
        ChamberSettings::lock((string) $given->business_id);

        return [Business::query()->findOrFail($given->business_id), ChamberPatient::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, ChamberPatient $patient, array $meta = []): void
    {
        Audit::record(PatientHouses::key($patient->house, 'patient.').$what, $patient, summary: __('chamber_patients.audit.'.$what, ['patient' => $patient->auditLabel()], 'bn'), meta: $meta, business: (string) $patient->business_id);
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form', bool $asks = false): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'chamber_patients', $asks);
    }
}
