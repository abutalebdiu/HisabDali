<?php

/*
 * M29.02 The prices of the markets around in the list of reports (module key
 * agri.market). Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 25).
 */

return [
    'module' => 'agri.market',
    'reports' => [
        [
            'key' => 'agri.market.prices',
            'label_bn' => 'বাজার দর', 'label_en' => 'Market prices',
            'description_bn' => 'আশপাশের হাট-বাজারে কোন ফসলের কত দাম জানানো হয়েছে, আর আগের চেয়ে কত কম-বেশি।',
            'description_en' => 'What was told of prices in the markets around, and how they moved.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'farm',
            'permission' => 'agri.market.price.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.market_prices.index', 'offline' => 'none', 'sort' => 130,
        ],
        [
            // The trend of one thing, opened from its page (not listed in the hub).
            'key' => 'agri.market.trend',
            'label_bn' => 'দামের ওঠানামা', 'label_en' => 'Price trend',
            'description_bn' => 'একটা ফসলের দাম দিন ধরে।',
            'description_en' => 'The price of one thing day by day.',
            'kind' => 'document', 'scope' => 'business', 'group' => 'farm',
            'permission' => 'agri.market.price.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => null, 'offline' => 'none', 'sort' => 131,
        ],
    ],
];
