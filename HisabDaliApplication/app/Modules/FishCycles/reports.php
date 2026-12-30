<?php

use App\Modules\FishCycles\Support\FishCard;

/* M85 The card of a fish farm on the first page. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 47). */
return [
    'module' => 'agri.fishery',
    'cards' => [[
        'module' => 'agri.fishery', 'key' => 'agri.fishery.farm_card', 'label_bn' => 'মাছের খামার', 'label_en' => 'Fish farm', 'permission' => 'agri.livestock.unit.view', 'money_permission' => 'agri.livestock.profit.view', 'requires_modules' => ['agri.fishery'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.fish_cycles.index', 'sort' => 1, 'provider' => FishCard::class,
    ]],
];
