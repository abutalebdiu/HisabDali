<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduStudent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M73.01 Names are not kept for ever (law of 2026, section 18(1)): once a
 * student left longer ago than the setting, or the guardian took the consent
 * back, and nothing is owed any more, the name is taken off by itself, every
 * day (routes/console.php). The page "names" says so beforehand. How long
 * regulations allow is not known yet: 24 months is an assumption. Added by
 * hand (batch 43).
 */
final class Wiping
{
    /**
     * Whose name goes on or before this day, by the rules of now.
     *
     * @return Collection<int, object{student: EduStudent, owed: int, day: string, refused: bool}> who owes something stays and is told
     */
    public static function due(Business $business, string $house, ?string $day = null): Collection
    {
        $day ??= EduSettings::today();
        $months = EduSettings::of($business)['wipe_months'];
        $limit = CarbonImmutable::parse($day)->subMonthsNoOverflow($months)->toDateString();
        $rows = Students::query($business, $house)->whereNotNull('left_on')->whereNull('wiped_at')
            ->where(fn ($q) => $q->where('left_on', '<=', $limit)->orWhereExists(fn ($c) => $c->from('edu_consents')->whereColumn('edu_consents.student_id', 'edu_students.id')->where('edu_consents.kind', EduConsent::DATA)->where('edu_consents.given', false)))
            ->with(['party', 'enrolments.group'])->orderBy('left_on')->orderBy('number')->limit(2000)->get();
        $ids = $rows->map(fn (EduStudent $s) => (string) $s->getKey())->all();
        $consents = Consents::now($business, $house, $ids);
        $owed = Students::owed($business, $house, $ids);

        return $rows->map(function (EduStudent $s) use ($consents, $owed, $months, $limit) {
            $id = (string) $s->getKey();
            $refused = ($consents[$id][EduConsent::DATA] ?? null)?->given === false;

            return ! $refused && $s->left_on->toDateString() > $limit ? null : (object) ['student' => $s, 'owed' => (int) ($owed[$id] ?? 0), 'day' => $s->left_on->toImmutable()->addMonthsNoOverflow($months)->toDateString(), 'refused' => $refused];
        })->filter()->values();
    }

    /** Every day: the names whose time has come. @return int how many */
    public static function run(): int
    {
        $n = 0;

        foreach (\App\Support\Privacy\Retention::free(EduStudent::query()->withoutGlobalScope('business'), 'mobile_numbers', 'business_id')->whereNotNull('left_on')->whereNull('wiped_at')->distinct()->get(['business_id', 'house']) as $some) {
            $business = Business::query()->find($some->business_id);

            if ($business === null) {
                continue;
            }

            foreach (self::due($business, $some->house) as $row) {
                if ($row->owed > 0) {
                    continue;
                }

                try {
                    $n += Students::wipe($row->student, $row->refused ? 'consent' : 'old')->wasChanged('wiped_at') ? 1 : 0;
                } catch (EduException) {
                    // Came back or owes something since the list was made: next time.
                }
            }
        }

        return $n;
    }
}
