<?php

/*
 * M51.04 The accounts by fund of a club, NGO or trust in the list of reports
 * (module key community.club); the page is that of the mosque, Funds\reports.php.
 * Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 32).
 */

return [
    'module' => 'community.club',
    'reports' => [
        [
            'key' => 'community.club.funds',
            'label_bn' => 'ফান্ডের হিসাব', 'label_en' => 'Accounts by fund',
            'description_bn' => 'নির্দিষ্ট কাজের জন্য দেওয়া টাকার ফান্ড আর সাধারণ ফান্ড পাশাপাশি: শুরুতে কত ছিল, কত এল আর গেল, কত সরানো হলো, এখন কত আছে।',
            'description_en' => 'All funds side by side: what each had, what came in, went out and was moved, and what is left.',
            'route_web' => 'panel.funds.report.club', 'sort' => 95,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.club.fund.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.club'], 'offline' => 'none',
        ],
    ],
];
