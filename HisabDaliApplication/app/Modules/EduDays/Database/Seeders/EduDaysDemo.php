<?php

namespace App\Modules\EduDays\Database\Seeders;

use App\Models\Business;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Support\Houses;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo of M74.03 and M75.03: the lessons of the last two weeks of a demo business, one of them not held, somebody late, somebody not there. Called by the demo seeders of EduBatches and EduTutor; writes nothing twice and sends no SMS. Added by hand (batch 44). */
final class EduDaysDemo
{
    public static function fill(Business $b, string $house, string $userId): void
    {
        if (Sessions::query($b, $house)->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(Lessons::today());
        $n = 0;

        foreach (Sessions::between($b, $house, $today->subDays(14)->toDateString(), $today->subDay()->toDateString()) as $day => $lessons) {
            foreach ($lessons->where('off', false) as $l) {
                if ($day < $l->batch->starts_on->toDateString()) {
                    continue;
                }

                $n++;
                $missed = $n % 7 === 4;
                $marks = $house === Houses::COACHING && ! $missed ? Sessions::students($b, $house, (string) $l->group->getKey(), $day)->values()->mapWithKeys(fn (EduEnrolment $e, int $i) => [(string) $e->student_id => match (true) {
                    $i === 1 && $n > 4 => EduPresence::ABSENT, ($i + $n) % 9 === 0 => EduPresence::LATE, ($i + $n) % 11 === 0 => EduPresence::TOLD, default => EduPresence::PRESENT
                }])->all() : null;
                Sessions::write($b, $house, ['group' => (string) $l->group->getKey(), 'day' => $day, 'from' => $l->from, 'state' => $missed ? EduSession::MISSED : EduSession::HELD, 'why' => $missed ? 'holiday' : null, 'late' => true, 'form_key' => (string) Str::uuid()] + ($marks === null ? [] : ['presences' => $marks]), $userId);
            }
        }
    }
}
