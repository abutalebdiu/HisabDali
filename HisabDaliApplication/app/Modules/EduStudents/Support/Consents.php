<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduStudent;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * M73.01 The consent of the guardians: the only writer of edu_consents. Each
 * yes and each taking back is a row of its own and is never changed; the
 * newest row of the guardian of now counts. Nobody is admitted without "data"
 * (law of 2026, section 9(1)); "sms" is asked on its own. Added by hand
 * (batch 43).
 */
final class Consents
{
    /**
     * May an SMS go to the guardian of these students? Both must stand: the
     * SMS and the keeping of the data itself.
     *
     * @param  list<string>  $studentIds
     * @return array<string, bool> student id => yes
     */
    public static function sms(Business $business, string $house, array $studentIds): array
    {
        $now = self::now($business, $house, $studentIds);

        return array_map(fn (array $k) => ($k[EduConsent::SMS] ?? null)?->given === true && ($k[EduConsent::DATA] ?? null)?->given === true, $now) + array_fill_keys($studentIds, false);
    }

    /** The text of the consent in a house: its own words where it keeps more (lang edu_students.<house>.consent, as Houses::say, batch 44), else the common ones. @param array<string, string|int> $with */
    public static function words(string $house, string $key, array $with = [], ?string $locale = null): string
    {
        $own = 'edu_students.'.$house.'.consent.'.$key;

        return (string) (Lang::has($own, $locale) ? __($own, $with, $locale) : __('edu_students.consent.'.$key, $with, $locale));
    }

    /** Which text of the consent is shown now: a school has another one than a coaching centre or a tutor. */
    public static function version(string $house): string
    {
        return (string) EduSettings::get($house === Houses::SCHOOL ? 'consent_version_school' : 'consent_version');
    }

    /** Was the yes given to a text of this version or a later one? Versions are "2026-12-2". */
    public static function covers(?EduConsent $row, string $version): bool
    {
        return $row?->given === true && version_compare(str_replace('-', '.', (string) $row->version), str_replace('-', '.', $version), '>=');
    }

    /**
     * The row that counts, for each student and kind; one query for all.
     *
     * @param  list<string>  $studentIds
     * @return array<string, array<string, EduConsent>> student id => kind => row
     */
    public static function now(Business $business, string $house, array $studentIds): array
    {
        $out = [];

        foreach (array_chunk(array_values(array_unique($studentIds)), 1000) as $ids) {
            $rows = EduConsent::query()->withoutGlobalScope('business')->selectRaw('distinct on (edu_consents.student_id, edu_consents.kind) edu_consents.*')
                ->join('edu_students', fn ($j) => $j->on('edu_students.id', '=', 'edu_consents.student_id')->on('edu_students.party_id', '=', 'edu_consents.party_id'))
                ->where('edu_consents.business_id', $business->getKey())->where('edu_consents.house', $house)->whereIn('edu_consents.student_id', $ids)
                ->orderBy('edu_consents.student_id')->orderBy('edu_consents.kind')->orderByDesc('edu_consents.seq')->get();

            foreach ($rows as $row) {
                $out[(string) $row->student_id][$row->kind] = $row;
            }
        }

        return $out;
    }

    /** Everything written of one student, the newest first. @return Collection<int, EduConsent> */
    public static function of(EduStudent $student): Collection
    {
        return EduConsent::query()->withoutGlobalScope('business')->where('student_id', $student->getKey())->with(['party', 'writer'])->orderByDesc('seq')->get();
    }

    /** A yes. @throws EduException consent_day */
    public static function take(EduStudent $student, string $kind, string $how, string $day, string $userId): EduConsent
    {
        in_array($how, EduConsent::HOWS, true) || throw new EduException('consent_how', [], 'how');

        return self::write($student, $kind, true, $how, $day, $userId);
    }

    /** Taken back; before that everything that was done stays lawful (section 13(4)). What follows is up to Students::refuse(). */
    public static function back(EduStudent $student, string $kind, string $how, string $day, string $userId): EduConsent
    {
        in_array($how, EduConsent::BACK_HOWS, true) || throw new EduException('consent_how', [], 'how');

        return self::write($student, $kind, false, $how, $day, $userId);
    }

    private static function write(EduStudent $student, string $kind, bool $given, string $how, string $day, string $userId): EduConsent
    {
        in_array($kind, EduConsent::KINDS, true) || throw new \InvalidArgumentException('Unknown consent: '.$kind);
        $day > EduSettings::today() && throw new EduException('consent_day', [], 'day');

        return DB::transaction(function () use ($student, $kind, $given, $how, $day, $userId) {
            EduSettings::lock((string) $student->business_id, $student->house);
            $business = Business::query()->findOrFail($student->business_id);
            $last = self::now($business, $student->house, [(string) $student->getKey()])[(string) $student->getKey()][$kind] ?? null;

            // The same answer once more (a form sent twice) is no new one.
            if ($last !== null && $last->given === $given && ($given === false || $last->version === self::version($student->house))) {
                return $last;
            }

            $row = new EduConsent;
            $row->forceFill([
                'business_id' => $student->business_id, 'house' => $student->house, 'student_id' => $student->getKey(), 'party_id' => $student->party_id, 'kind' => $kind, 'given' => $given,
                'day' => $day, 'how' => $how, 'version' => self::version($student->house), 'created_by' => $userId, 'created_at' => now(),
            ])->save();
            Audit::record(Houses::key($student->house, 'consent.'.($given ? 'given' : 'back')), $student, summary: __('edu_students.audit.consent_'.($given ? 'given' : 'back').'_'.$kind, ['student' => $student->auditLabel()], 'bn'), meta: ['kind' => $kind, 'how' => $how, 'version' => $row->version], business: (string) $student->business_id);

            return $row;
        });
    }
}
