<?php

/*
 * M38.02 The dashboard card "দৈনিক জমা" (module key transport.collection), read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 21).
 */

use App\Modules\DailyDeposits\Support\Cards\DepositsCard;

return [
    'module' => 'transport.collection',
    'reports' => [],
    'cards' => [
        [
            'key' => 'transport.collection.today', 'label_bn' => 'আজকের দৈনিক জমা', 'label_en' => 'Daily deposit today',
            'permission' => 'transport.collection.deposit.view', 'money_permission' => null,
            'widget' => 'totals', 'period_aware' => false, 'max_rows' => 3, 'empty' => 'hide', 'offline' => 'local',
            'route_web' => 'panel.daily_deposits.index', 'requires_modules' => ['transport.collection'], 'sort' => 15, 'provider' => DepositsCard::class,
        ],
    ],
];
