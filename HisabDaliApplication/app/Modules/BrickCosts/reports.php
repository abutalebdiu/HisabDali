<?php

/* M72.02 What a season of a brick kiln cost, in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 42). */

return [
    'module' => 'commerce.brick',
    'reports' => [
        ['key' => 'commerce.brick.costs', 'label_bn' => 'ভাটার খরচ ও হাজারে খরচ', 'label_en' => 'Costs of the kiln and of a thousand bricks',
            'description_bn' => 'মৌসুম, মাস ও রাউন্ড ধরে কয়লা, মাটি, গাড়ি ও মজুরি, আর এক হাজার ইটে কত খরচ, আগের মৌসুমের পাশে।', 'description_en' => 'Coal, soil, trucks and wages by season, month and round, and the cost of a thousand bricks beside the season before.',
            'route_web' => 'panel.brick_costs.report', 'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.brick'], 'business_types' => ['brick'], 'permission' => 'commerce.brick.cost.view', 'money_permission' => 'commerce.brick.cost.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'offline' => 'none', 'sort' => 110],
    ],
    'cards' => [],
];
