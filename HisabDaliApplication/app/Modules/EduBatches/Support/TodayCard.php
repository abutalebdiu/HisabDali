<?php

namespace App\Modules\EduBatches\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;

/** M74.01 First page: the lessons of today by the clock, those that are off left out. No student and no teacher. It only reads. Added by hand (batch 43). */
final class TodayCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $rows = Lessons::on($b, Lessons::today(), Houses::COACHING)->reject(fn (object $l) => $l->off)->map(fn (object $l) => ['label' => $l->group->label().(blank($l->room) ? '' : ' · '.Lessons::roomText($l->room)), 'amount' => Lessons::clock($l->from)])->values()->all();

        return ['empty' => $rows === [], 'rows' => $rows];
    }
}
