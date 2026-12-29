<?php

/*
 * M68.04 Costs of events in the list of reports (module key service.events). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 40).
 */

return [
    'module' => 'service.events',
    'reports' => [
        [
            'key' => 'service.events.costs',
            'label_bn' => 'অনুষ্ঠানের খরচ', 'label_en' => 'Costs of events',
            'description_bn' => 'মাস বা অনুষ্ঠান ধরে বাজার, বাবুর্চি, নিজের লোক, ভাড়ার জিনিস আর গাড়িতে কত খরচ হলো।',
            'description_en' => 'By month or event: bazar, cooks, own people, hired things and van.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'service.events.cost.view', 'money_permission' => 'service.events.cost.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.event_costs.report', 'requires_modules' => ['service.events'], 'offline' => 'none', 'sort' => 121,
        ],
    ],
    'cards' => [],
];
