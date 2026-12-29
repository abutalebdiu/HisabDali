<?php

/*
 * M67.04 Supply to shops and outlets in the list of reports (module key commerce.bakery).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 40).
 */

$one = fn (string $key, string $bn, string $en, string $saidBn, string $saidEn, string $route, int $sort) => [
    'key' => $key, 'label_bn' => $bn, 'label_en' => $en, 'description_bn' => $saidBn, 'description_en' => $saidEn, 'route_web' => $route, 'sort' => $sort,
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.bakery'], 'business_types' => ['bakery'],
    'permission' => 'commerce.bakery.supply.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'commerce.bakery',
    'reports' => [
        $one('commerce.bakery.outlet_dues', 'কোন দোকানে কত বাকি', 'Dues of shops', 'যেসব দোকানে মাল দেন তাদের কার কত বাকি, কত দিন পেরিয়েছে।', 'What each shop you supply owes, and how many days it is over.', 'panel.bake_outlets.index', 100),
        $one('commerce.bakery.outlet_statement', 'এক দোকানের হিসাব', 'Account of one shop', 'এক সপ্তাহ বা মাসে মাল, ফেরত ও টাকা দিনে দিনে।', 'Goods, returns and money day by day for a week or a month.', 'panel.bake_outlets.statements', 101),
        $one('commerce.bakery.outlet_goods', 'দোকান ও আউটলেটে মাল দেওয়ার হিসাব', 'Goods given to shops and outlets', 'দোকান বা পণ্য ধরে কত দিলেন, কত ফেরত এলো।', 'What was given and what came back, by shop or by good.', 'panel.bake_supplies.report', 102),
    ],
];
