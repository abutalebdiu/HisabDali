<?php

/*
 * M73.05 Income and costs of a school or madrasa and its accounts by fund, in
 * the list of reports. Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 43).
 */

$report = fn (array $own) => $own + ['kind' => 'report', 'scope' => 'business', 'group' => 'money', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['education.school'], 'offline' => 'none'];

return [
    'module' => 'education.school',
    'reports' => [
        $report([
            'key' => 'education.school.accounts', 'label_bn' => 'প্রতিষ্ঠানের আয় ও খরচ', 'label_en' => 'Income and costs of the institution',
            'description_bn' => 'মাস বা তহবিল ধরে ফি, দান, অন্য আয়, খরচ, বেতন আর কত থাকল।', 'description_en' => 'Fees, donations, other income, costs, pay and what is left, by month or by fund.',
            'permission' => 'education.school.cost.view', 'route_web' => 'panel.school_costs.report', 'sort' => 74,
        ]),
        $report([
            'key' => 'education.school.funds', 'label_bn' => 'তহবিলের হিসাব', 'label_en' => 'Accounts by fund',
            'description_bn' => 'লিল্লাহ বোর্ডিং, এতিমখানা, যাকাত ও সাধারণ তহবিল পাশাপাশি: শুরুতে কত ছিল, কত এল আর গেল, এখন কত আছে।', 'description_en' => 'Lillah boarding, orphanage, zakat and the general fund side by side: what came in, went out and is left.',
            'permission' => 'education.school.fund.view', 'route_web' => 'panel.funds.report.school', 'sort' => 77,
        ]),
    ],
];
