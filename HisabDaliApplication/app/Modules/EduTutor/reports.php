<?php

/*
 * M75 The first page of a private tutor: what came in this month, what is
 * owed, how many students and lessons. His report of income and dues is of
 * EduReports. Read by App\Modules\Reports\Support\ReportRegistry. Added by
 * hand (batch 44).
 */

use App\Modules\EduTutor\Support\TutorCard;

return [
    'module' => 'education.tutor',
    'reports' => [],
    'cards' => [
        ['module' => 'education.tutor', 'key' => 'education.tutor.month_card', 'label_bn' => 'এই মাস', 'label_en' => 'This month', 'permission' => 'education.tutor.student.view', 'money_permission' => 'education.tutor.fee.view',
            'requires_modules' => ['education.tutor'], 'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 4, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.tutor_fees.index', 'sort' => 1, 'provider' => TutorCard::class],
    ],
];
