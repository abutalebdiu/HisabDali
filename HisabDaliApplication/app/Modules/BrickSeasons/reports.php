<?php

use App\Modules\BrickSeasons\Support\KilnCard;

/* M72.01 The kiln on the first page: how many bricks are where. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 42). */

return [
    'module' => 'commerce.brick',
    'reports' => [],
    'cards' => [
        [
            'key' => 'commerce.brick.kiln_card', 'label_bn' => 'আজকের ভাটা', 'label_en' => 'The kiln today',
            'permission' => 'commerce.brick.season.view', 'money_permission' => null,
            'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 4, 'empty' => 'hide', 'offline' => 'last_copy',
            'route_web' => 'panel.brick_seasons.index', 'sort' => 1, 'provider' => KilnCard::class,
        ],
    ],
];
