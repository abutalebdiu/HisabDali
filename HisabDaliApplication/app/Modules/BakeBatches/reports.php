<?php

/*
 * M67.02 What a bakery made, sold and wasted in the list of reports (module key commerce.bakery). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 40).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.bakery'], 'business_types' => ['bakery'], 'permission' => 'commerce.bakery.batch.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'offline' => 'none'];

return [
    'module' => 'commerce.bakery',
    'reports' => [
        ['key' => 'commerce.bakery.days', 'label_bn' => 'বানানো, বিক্রি ও নষ্টের হিসাব', 'label_en' => 'Made, sold and wasted',
            'description_bn' => 'কোন মাল কত বানানো, কত বিক্রি, কত ফেরত এলো, কত নষ্ট আর কত আছে; দিন ধরেও।', 'description_en' => 'What was made, sold, came back, wasted and is left of each good, also day by day.',
            'route_web' => 'panel.bake_days.report', 'sort' => 97] + $more,
        ['key' => 'commerce.bakery.waste', 'label_bn' => 'নষ্ট ও ফেলে দেওয়া', 'label_en' => 'Spoiled and thrown away',
            'description_bn' => 'কোন মাল কত নষ্ট হলো, কেন, আর বানানোর কত ভাগ।', 'description_en' => 'How much of each good was thrown away, why, and its share of what was made.',
            'route_web' => 'panel.bake_days.waste', 'sort' => 98] + $more,
        ['key' => 'commerce.bakery.made', 'label_bn' => 'যা যা বানানো হয়েছে', 'label_en' => 'What was made',
            'description_bn' => 'কোন দিন কী কত বানানো হলো, কে বানালেন।', 'description_en' => 'What was made each day, how much and by whom.',
            'route_web' => 'panel.bake_batches.list', 'sort' => 99] + $more,
    ],
    'cards' => [],
];
