<?php

use App\Modules\MfsFloats\Support\FloatsCard;

/*
 * M65.01 The floats and the drawer of an agent on the dashboard (module key commerce.mfs_agent).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 39).
 */

return [
    'module' => 'commerce.mfs_agent',
    'reports' => [],
    'cards' => [
        [
            'key' => 'commerce.mfs_agent.floats_card', 'label_bn' => 'ফ্লোট ও হাতের ক্যাশ', 'label_en' => 'Floats and cash in hand',
            'permission' => 'commerce.mfs_agent.float.view', 'money_permission' => 'commerce.mfs_agent.float.view',
            'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 10, 'empty' => 'hide', 'offline' => 'last_copy',
            'route_web' => 'panel.mfs_floats.index', 'sort' => 1, 'provider' => FloatsCard::class,
        ],
    ],
];
