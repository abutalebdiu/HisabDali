<?php

namespace App\Modules\EduTutor\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduReports\Support\FeeReport;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M75 First page of a tutor: money of this month and what is owed (only for who may see fees), students, lessons taught this month. No names. It only reads. Added by hand (batch 44). */
final class TutorCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = EduSettings::today();
        $students = Students::query($b, Houses::TUTOR)->whereNull('left_on')->count();
        $now = $money ? ['taken' => FeeReport::now($b, Houses::TUTOR)['taken'], 'owed' => FeeDesk::due($b)] : ['taken' => 0, 'owed' => 0];
        $lessons = class_exists(Sessions::class) ? Sessions::taught($b, Houses::TUTOR, substr($today, 0, 7).'-01', $today)->count() : 0;
        $row = fn (string $key, string $amount) => ['label' => __('tutor_tuitions.card.'.$key), 'amount' => $amount];

        return ['empty' => $students === 0 && $now['owed'] === 0, 'rows' => [...($money ? [$row('taken', Money::show($now['taken'])), $row('owed', Money::show($now['owed']))] : []), $row('students', Display::number($students)), $row('lessons', (string) __('tutor_tuitions.card.days', ['n' => Display::number($lessons)]))]];
    }
}
