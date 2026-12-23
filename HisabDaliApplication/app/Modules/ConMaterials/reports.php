<?php

/*
 * M45.04 Materials of the sites in the list of reports (module key service.contractor). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 28).
 */

return [
    'module' => 'service.contractor',
    'reports' => [
        [
            'key' => 'service.contractor.materials',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['service.contractor'],
            'permission' => 'service.contractor.material.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
            'label_bn' => 'সাইটের মালামাল', 'label_en' => 'Materials on sites',
            'description_bn' => 'কোন সাইটে কোন মাল কত গেল, কত লাগল, কত আছে।',
            'description_en' => 'How much of each material went to each site, was used and is still there.',
            'route_web' => 'panel.con_materials.items', 'sort' => 111,
        ],
    ],
    'cards' => [],
];
