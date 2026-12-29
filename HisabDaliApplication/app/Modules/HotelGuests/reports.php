<?php

/*
 * M69.03 The guest book of a hotel in the list of reports (module key service.hotel). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 41).
 */

return [
    'module' => 'service.hotel',
    'reports' => [
        [
            'key' => 'service.hotel.guests',
            'label_bn' => 'অতিথির খাতা', 'label_en' => 'Guest book',
            'description_bn' => 'কোন দিন কে কোন রুমে ছিলেন, কোথা থেকে এসেছেন, কখন এসেছেন আর গেছেন।',
            'description_en' => 'Who was in which room on which day, from where, when they came and left.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'service.hotel.guest.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['xlsx', 'csv'],
            'route_web' => 'panel.hotel_guests.index', 'requires_modules' => ['service.hotel'], 'offline' => 'none', 'sort' => 131,
        ],
    ],
    'cards' => [],
];
