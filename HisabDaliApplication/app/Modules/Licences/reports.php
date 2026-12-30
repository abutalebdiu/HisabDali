<?php

/*
 * M60.05, M61.05 The card of the dashboard about licences that have ended or are not there. Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 37).
 */

use App\Modules\Licences\Support\Cards\LicencesCard;

return [
    'module' => 'core.document',
    'reports' => [],
    'cards' => [
        [
            'key' => 'core.document.licences', 'label_bn' => 'লাইসেন্স ও কাগজ', 'label_en' => 'Licences and papers',
            'permission' => 'core.document.document.view', 'money_permission' => null,
            'widget' => 'list', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'last_copy', 'business_types' => ['feed', 'ricemill', 'brick', 'vet', 'pharmacy', 'fish'],
            'route_web' => 'panel.licences.index', 'requires_modules' => ['core.document'], 'sort' => 71, 'provider' => LicencesCard::class,
        ],
    ],
];
