<?php

/*
 * M61.02, M61.03 A season of a cold storage in the list of reports (module key agri.rice_mill).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 37).
 */

return [
    'module' => 'agri.rice_mill',
    'reports' => [
        [
            'key' => 'agri.rice_mill.storage',
            'label_bn' => 'হিমাগারের বস্তা ও ভাড়া', 'label_en' => 'Sacks and rent of the cold storage',
            'description_bn' => 'মৌসুম ধরে কৃষক ও ঘর অনুযায়ী কত বস্তা এলো, গেল, আছে; ভাড়ার বিল, পাওয়া ও বাকি।',
            'description_en' => 'By season, for each farmer and room: sacks in, out and still there; rent billed, received and owed.',
            'route_web' => 'panel.cold_rents.report', 'sort' => 84,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.rice_mill'], 'business_types' => ['ricemill'],
            'permission' => 'agri.rice_mill.rent.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
