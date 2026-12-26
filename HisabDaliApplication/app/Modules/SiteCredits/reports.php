<?php

/*
 * M64.02 Dues by site in the list of reports (module key commerce.hardware).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 38).
 */

$one = fn (string $key, string $bn, string $en, string $saidBn, string $saidEn, string $route, int $sort) => [
    'key' => $key, 'label_bn' => $bn, 'label_en' => $en, 'description_bn' => $saidBn, 'description_en' => $saidEn, 'route_web' => $route, 'sort' => $sort,
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.hardware'], 'business_types' => ['hardware'],
    'permission' => 'commerce.hardware.site.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'commerce.hardware',
    'reports' => [
        $one('commerce.hardware.site_dues', 'কোন সাইটে কত বাকি', 'Dues by site', 'গ্রাহক ও সাইট ধরে মাল, টাকা আর বাকি; যেটা সবচেয়ে পুরোনো সেটা আগে।', 'Goods, money and dues by customer and site, the oldest first.', 'panel.site_credits.index', 91),
        $one('commerce.hardware.site_statement', 'এক গ্রাহক বা সাইটের হিসাব', 'Statement of a customer or site', 'মাল, ফেরত ও টাকা দিনে দিনে, প্রতিবারের পরে কত বাকি।', 'Goods, returns and money by day, and what was owed after each.', 'panel.site_credits.statements', 92),
        $one('commerce.hardware.site_months', 'সাইট ও মাস ধরে মাল আর টাকা', 'Goods and money by site and month', 'কোন মাসে কোন সাইটে কত টাকার মাল গেল, কত ফেরত এলো, কত টাকা পেলেন।', 'What went to each site in each month, what came back and what was paid.', 'panel.site_credits.report', 93),
    ],
    'cards' => [],
];
