<?php

/*
 * M62.05 Sales of an Eid season in the list of reports (module key
 * commerce.tailoring). Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 38).
 */

return [
    'module' => 'commerce.tailoring',
    'reports' => [
        [
            'key' => 'commerce.tailoring.eid_season',
            'label_bn' => 'ঈদের বিক্রি ও ছাড়', 'label_en' => 'Eid sales and discounts',
            'description_bn' => 'একটা মৌসুমের বিক্রি দিন, ধরন ও কাপড় ধরে, কত ছাড় দেওয়া হলো, আর আগের মৌসুমের পাশে কেমন।',
            'description_en' => 'Sales of a season by day, category and good, what was given off, and how it stands beside another season.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.sales.sale.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.eid_seasons.index', 'requires_modules' => ['commerce.tailoring'], 'offline' => 'none', 'sort' => 68,
        ],
    ],
    'cards' => [],
];
