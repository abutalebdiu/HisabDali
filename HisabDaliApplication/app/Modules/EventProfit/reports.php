<?php

/*
 * M68.06 Profit and loss of events in the list of reports (module key service.events). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 41).
 */

return [
    'module' => 'service.events',
    'reports' => [
        [
            'key' => 'service.events.profit',
            'label_bn' => 'অনুষ্ঠানের লাভ-ক্ষতি', 'label_en' => 'Profit and loss of events',
            'description_bn' => 'প্রতি অনুষ্ঠানে কত এলো, কত খরচ হলো আর কত থাকল; মাস, অনুষ্ঠানের ধরন আর হল ধরেও।',
            'description_en' => 'What each event brought, what it cost and what was left; also by month, kind of event and hall.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'service.events.profit.view', 'money_permission' => 'service.events.profit.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.event_profits.index', 'requires_modules' => ['service.events'], 'offline' => 'none', 'sort' => 122,
        ],
    ],
    'cards' => [],
];
