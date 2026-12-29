<?php

/*
 * M77.03 The account of referring doctors in the list of reports (module key health.diagnostic). Read by
 * App\Modules\Reports\Support\ReportRegistry. Its words say nothing of money: the list is there while ReferralGate is shut too.
 * Added by hand (batch 45).
 */

return [
    'module' => 'health.diagnostic',
    'reports' => [
        [
            'key' => 'health.diagnostic.referrers',
            'label_bn' => 'রেফার করা ডাক্তার', 'label_en' => 'Referring doctors',
            'description_bn' => 'কোন ডাক্তারের কাছ থেকে কয়টা বিল আর কয়টা টেস্ট এসেছে।',
            'description_en' => 'How many bills and tests came by which doctor.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'health.diagnostic.referrer.view', 'money_permission' => 'health.diagnostic.referrer.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.diag_referrers.index', 'requires_modules' => ['health.diagnostic'], 'business_types' => ['diagnostic'], 'offline' => 'none', 'sort' => 176,
        ],
    ],
    'cards' => [],
];
