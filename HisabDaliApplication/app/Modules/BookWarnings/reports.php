<?php

/*
 * M36.06 Warnings about the books on the dashboard (module key core.report).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other
 * module's reports.php. Added by hand (batch 24).
 */

use App\Modules\BookWarnings\Support\Cards\WarningCard;

return [
    'module' => 'core.report',
    'cards' => [
        [
            'key' => 'core.report.warning_card', 'label_bn' => 'মিলিয়ে দেখুন', 'label_en' => 'Worth another look',
            'permission' => 'core.report.warning.view', 'money_permission' => null,
            'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 4, 'empty' => 'hide', 'offline' => 'last_copy',
            'route_web' => 'panel.book_warnings.index', 'sort' => 12, 'provider' => WarningCard::class,
        ],
    ],
];
