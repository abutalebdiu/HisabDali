<?php

/*
 * M34.04 Registry declarations of the Documents module (module key core.document). Added by hand
 * (batch 11). Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php.
 *
 * One dashboard card, "কাগজের মেয়াদ": papers that have ended or end within the reminder time, the
 * same papers the page panel.documents.expiry counts, and only those the person may see.
 */

use App\Modules\Documents\Support\Cards\ExpiringPapersCard;

return [
    'module' => 'core.document',
    'reports' => [],
    'cards' => [
        [
            'key' => 'core.document.expiry', 'label_bn' => 'কাগজের মেয়াদ', 'label_en' => 'Paper expiry',
            'permission' => 'core.document.document.view', 'money_permission' => null,
            'widget' => 'list', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'local',
            'route_web' => 'panel.documents.expiry', 'requires_modules' => ['core.document'], 'sort' => 70, 'provider' => ExpiringPapersCard::class,
        ],
    ],
];
