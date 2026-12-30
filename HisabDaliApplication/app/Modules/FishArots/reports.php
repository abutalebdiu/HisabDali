<?php

/*
 * M85.04 The account with an arotdar in the list of reports (module key agri.fishery).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 47).
 */

return [
    'module' => 'agri.fishery',
    'reports' => [
        [
            'key' => 'agri.fishery.arot',
            'label_bn' => 'আড়তদারের হিসাব', 'label_en' => 'Accounts with arotdars',
            'description_bn' => 'কোন আড়তদারের কাছে মাছের দাম কত পাবেন, দাদন কত, দিনে দিনে কী হলো। তাঁর খাতার সাথে মেলানোর জন্য।',
            'description_en' => 'What each arotdar owes for fish, the dadon, and what happened day by day, to compare with his khata.',
            'route_web' => 'panel.fish_arots.index', 'sort' => 83,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.fishery'], 'business_types' => ['fish'],
            'permission' => 'agri.fishery.arot.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
