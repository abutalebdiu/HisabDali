<?php

/*
 * M60.02 Credit to farmers in the list of reports (module key commerce.feed_shop).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 36).
 */

$one = fn (string $key, string $bn, string $en, string $saidBn, string $saidEn, string $route, int $sort) => [
    'key' => $key, 'label_bn' => $bn, 'label_en' => $en, 'description_bn' => $saidBn, 'description_en' => $saidEn, 'route_web' => $route, 'sort' => $sort,
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.feed_shop'], 'business_types' => ['feed'],
    'permission' => 'commerce.feed_shop.credit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'commerce.feed_shop',
    'reports' => [
        $one('commerce.feed_shop.credit', 'খামারির টাকা আদায়ের তারিখ', 'Collection days of farmers', 'কোন খামারির কোন ব্যাচে কত বাকি, কবে পাওয়ার কথা, কতবার দিন বদলেছে।', 'What each farmer owes for which batch, when it is expected, and how often the day changed.', 'panel.farmer_credits.index', 80),
        $one('commerce.feed_shop.farmer', 'এক খামারির হিসাব', 'Account with one farmer', 'মাল, ফেরত ও টাকা দিনে দিনে, প্রতিবারের পরে কত বাকি।', 'Goods, returns and money by day, and what was owed after each.', 'panel.farmer_credits.people', 81),
    ],
    'cards' => [],
];
