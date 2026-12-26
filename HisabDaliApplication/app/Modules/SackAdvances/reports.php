<?php

/*
 * M61.04 Advances of lenders against sacks in the list of reports (module key agri.rice_mill). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 37).
 */

return [
    'module' => 'agri.rice_mill',
    'reports' => [
        ['key' => 'agri.rice_mill.sack_advances', 'label_bn' => 'বস্তার বিপরীতে ঋণদাতার অগ্রিম', 'label_en' => 'Advances of lenders against sacks',
            'description_bn' => 'কোন ঋণদাতা কোন কৃষককে কত দিয়েছে, কত ফেরত এসেছে, কত বস্তা আটকে আছে।', 'description_en' => 'What each lender gave to which farmer, what was paid back and how many sacks are held.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.rice_mill'], 'business_types' => ['ricemill'], 'permission' => 'agri.rice_mill.advance.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none', 'route_web' => 'panel.sack_advances.index', 'sort' => 88],
    ],
    'cards' => [],
];
