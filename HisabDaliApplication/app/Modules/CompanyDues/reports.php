<?php

/*
 * M60.03 Companies of a feed shop in the list of reports (module key commerce.feed_shop).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 36).
 */

$more = ['route_web' => 'panel.company_dues.index', 'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.feed_shop'], 'business_types' => ['feed'], 'permission' => 'commerce.feed_shop.company.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'commerce.feed_shop',
    'reports' => [
        ['key' => 'commerce.feed_shop.companies', 'label_bn' => 'কোম্পানির হিসাব', 'label_en' => 'Accounts with companies',
            'description_bn' => 'কোন কোম্পানি কত পাবে, কতটার দিন পেরিয়েছে, সামনে কবে দিতে হবে; আর এক কোম্পানির কেনা, টাকা, ফেরত ও কমিশন দিনে দিনে।', 'description_en' => 'What is owed to each company, how much of it is late, and the account with one company day by day.', 'sort' => 83] + $more,
    ],
    'cards' => [],
];
