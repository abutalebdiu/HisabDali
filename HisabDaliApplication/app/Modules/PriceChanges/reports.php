<?php

/*
 * M64.04 Prices of companies over time in the list of reports (module key commerce.hardware).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 39).
 */

return [
    'module' => 'commerce.hardware',
    'reports' => [
        ['key' => 'commerce.hardware.price_changes', 'label_bn' => 'কোম্পানির দাম কবে কত হলো', 'label_en' => 'Prices of companies over time',
            'description_bn' => 'কোন দিন থেকে কোন মালের দাম কত থেকে কত হলো, কোম্পানি, ব্র্যান্ড বা মাল ধরে।', 'description_en' => 'From which day the price of which good went from what to what, by company, brand or good.',
            'permission' => 'core.inventory.item.view', 'route_web' => 'panel.price_changes.report', 'sort' => 95,
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.hardware'], 'business_types' => ['hardware'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'],
    ],
    'cards' => [],
];
