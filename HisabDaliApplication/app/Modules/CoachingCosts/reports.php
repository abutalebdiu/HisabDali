<?php

use App\Modules\CoachingCosts\Support\CoachingMonthCard;

/*
 * M74.05 Costs of a coaching centre and what each batch leaves over, in the
 * list of reports, and the card of the first page. Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 44).
 */

$one = fn (array $own) => $own + ['kind' => 'report', 'scope' => 'business', 'group' => 'money', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['education.coaching'], 'business_types' => ['coaching'], 'offline' => 'none'];

return [
    'module' => 'education.coaching',
    'reports' => [
        $one([
            'key' => 'education.coaching.profit', 'label_bn' => 'ব্যাচ ধরে লাভ', 'label_en' => 'Profit by batch',
            'description_bn' => 'কোন ব্যাচে কত এলো, শিক্ষক আর অন্য খরচে কত গেল, কত থাকল।', 'description_en' => 'What each batch brought in, what teachers and other costs took, and what is left.',
            'permission' => 'education.coaching.profit.view', 'money_permission' => 'education.coaching.profit.view', 'route_web' => 'panel.coaching_profit.index', 'sort' => 62,
        ]),
        $one([
            'key' => 'education.coaching.costs', 'label_bn' => 'কোচিংয়ের খরচ', 'label_en' => 'Costs of the centre',
            'description_bn' => 'মাস ধরে ভাড়া, বিদ্যুৎ, শিট ও অন্য খরচ, পুরো কোচিংয়ের বা এক ব্যাচের।', 'description_en' => 'Rent, power, sheets and other costs of a month, of the whole centre or of one batch.',
            'permission' => 'education.coaching.cost.view', 'money_permission' => 'education.coaching.cost.view', 'route_web' => 'panel.coaching_costs.index', 'sort' => 63,
        ]),
    ],
    'cards' => [[
        'module' => 'education.coaching', 'key' => 'education.coaching.month_card', 'label_bn' => 'এই মাসের হিসাব', 'label_en' => 'This month',
        'permission' => 'education.coaching.profit.view', 'money_permission' => 'education.coaching.profit.view', 'requires_modules' => ['education.coaching'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 3, 'empty' => 'hide', 'offline' => 'last_copy',
        'route_web' => 'panel.coaching_profit.index', 'sort' => 3, 'provider' => CoachingMonthCard::class,
    ]],
];
