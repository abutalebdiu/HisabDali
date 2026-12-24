<?php

/*
 * M50.04 The accounts by fund of a building in the list of reports (module key
 * community.building); the page is that of the mosque, Funds\reports.php.
 * Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 31).
 */

return [
    'module' => 'community.building',
    'reports' => [
        [
            'key' => 'community.building.funds',
            'label_bn' => 'ফান্ডের হিসাব', 'label_en' => 'Accounts by fund',
            'description_bn' => 'রিজার্ভ ও অন্য ফান্ডে শুরুতে কত ছিল, কোন খাতে কত এল আর গেল, এক ফান্ড থেকে আরেকটায় কত সরানো হলো, এখন কত আছে।',
            'description_en' => 'What every fund had, what came in and went out by heading, what was moved between funds, and what is left.',
            'route_web' => 'panel.funds.report.building', 'sort' => 87,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.building.fund.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.building'], 'offline' => 'none',
        ],
        [
            // The page is CommunityWorks\Controllers\WorkController::report().
            'key' => 'community.building.works',
            'label_bn' => 'ভবনের বড় মেরামতের খরচ', 'label_en' => 'Big repairs of the building',
            'description_bn' => 'প্রতিটি বড় মেরামতে কত খরচ হয়েছে আর বাজেট কত ছিল।',
            'description_en' => 'What each big repair cost and what its budget was.',
            'route_web' => 'panel.building_works.report', 'sort' => 86,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.building.cost.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.building'], 'offline' => 'none',
        ],
    ],
];
