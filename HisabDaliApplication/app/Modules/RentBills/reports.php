<?php

/*
 * M55.03 What tenants were billed and what they paid, in the list of reports.
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 34).
 */

return [
    'module' => 'home.rent',
    'reports' => [
        [
            'key' => 'home.rent.collection', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'ভাড়া আদায়', 'label_en' => 'Rent collected',
            'description_bn' => 'মাস বা বছরে কোন বাড়ি বা ভাড়াটিয়ার কত বিল হয়েছে আর কত টাকা পাওয়া গেছে।',
            'description_en' => 'What was billed and what was paid in a month or a year, by house, tenant or month.',
            'permission' => 'home.rent.bill.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['home.rent'], 'offline' => 'none', 'route_web' => 'panel.rent_bills.report', 'sort' => 93,
        ],
        [
            'key' => 'home.rent.dues', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'কোন ভাড়াটিয়ার কত বাকি', 'label_en' => 'What tenants owe',
            'description_bn' => 'বাড়ি ধরে কার কত ভাড়া ও বিল বাকি, আর কবে থেকে।',
            'description_en' => 'Rent and bills owed by house, and since when.',
            'permission' => 'home.rent.bill.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.rent'], 'offline' => 'none', 'route_web' => 'panel.rent_dues.index', 'sort' => 94,
        ],
    ],
];
