<?php

namespace App\Modules\EduBatches\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/** M73, M74 First page: how many students, classes or batches, and who was admitted this month. Numbers only, no names. It only reads. Added by hand (batch 43). */
abstract class StudentsCard implements CardProvider
{
    protected const HOUSE = '';

    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $today = EduSettings::today();
        $here = Students::query($b, static::HOUSE)->whereNull('left_on')->selectRaw('count(*) as n, count(*) filter (where admitted_on between ? and ?) as fresh', [substr($today, 0, 7).'-01', $today])->toBase()->first();
        $rows = ['students' => (int) $here->n, (static::HOUSE === Houses::SCHOOL ? 'groups' : 'batches') => Groups::query($b, static::HOUSE)->where('state', 'open')->count(), 'new' => (int) $here->fresh];

        return ['empty' => $rows['students'] === 0, 'rows' => array_map(fn (string $k, int $n) => ['label' => __('coaching_batches.card.'.$k), 'amount' => Display::number($n)], array_keys($rows), $rows)];
    }
}
