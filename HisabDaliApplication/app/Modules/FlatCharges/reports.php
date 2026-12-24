<?php

/*
 * M50.02 What the flats of a building paid, in the list of reports. Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 31).
 */

return [
    'module' => 'community.building',
    'reports' => [
        [
            'key' => 'community.building.charges', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'ফ্ল্যাটের সার্ভিস চার্জ জমা', 'label_en' => 'What flats paid',
            'description_bn' => 'কোন মাসে বা কোন ফ্ল্যাট থেকে কত সার্ভিস চার্জ, রিজার্ভ ফান্ড, অন্য পাওনা আর জরিমানা জমা হয়েছে।',
            'description_en' => 'Service charge, reserve fund, other dues and fines taken by month, flat or kind.',
            'permission' => 'community.building.charge.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['community.building'], 'offline' => 'none', 'route_web' => 'panel.flat_charges.report', 'sort' => 84,
        ],
    ],
];
