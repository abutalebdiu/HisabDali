<?php

use App\Modules\EduBatches\Support\CoachingStudentsCard;
use App\Modules\EduBatches\Support\SchoolStudentsCard;
use App\Modules\EduBatches\Support\TodayCard;

/*
 * M73, M74 The first page of a school and of a coaching centre: today's
 * lessons and how many students there are. The card of fees is of EduReports.
 * Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 43).
 */

$card = fn (string $area, string $key, string $bn, string $en, string $may, string $route, int $sort, int $rows, string $provider) => [
    'module' => $area, 'key' => $area.'.'.$key, 'label_bn' => $bn, 'label_en' => $en, 'permission' => $area.'.'.$may, 'money_permission' => null,
    'requires_modules' => [$area], 'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => $rows, 'empty' => 'hide', 'offline' => 'last_copy',
    'route_web' => $route, 'sort' => $sort, 'provider' => $provider,
];

return [
    'module' => 'education.coaching',
    'reports' => [],
    'cards' => [
        $card('education.coaching', 'today_card', 'আজকের ক্লাস', 'Lessons today', 'batch.view', 'panel.coaching_batches.today', 1, 10, TodayCard::class),
        $card('education.coaching', 'students_card', 'ছাত্রছাত্রী', 'Students', 'student.view', 'panel.coaching_students.index', 2, 3, CoachingStudentsCard::class),
        $card('education.school', 'students_card', 'ছাত্রছাত্রী', 'Students', 'student.view', 'panel.school_students.index', 2, 3, SchoolStudentsCard::class),
    ],
];
