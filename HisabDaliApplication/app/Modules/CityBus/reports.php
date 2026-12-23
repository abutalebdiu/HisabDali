<?php

/*
 * M40.03 The report of the city buses and the account of an owner in the list
 * of reports (module key transport.city_bus). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 26).
 */

return [
    'module' => 'transport.city_bus',
    'reports' => [
        [
            'key' => 'transport.city_bus.report',
            'label_bn' => 'সিটি বাসের রিপোর্ট', 'label_en' => 'Report of city buses',
            'description_bn' => 'বাস, দিন, রুট বা সুপারভাইজার ধরে টিকিট বিক্রি, খরচ, যা মিলেনি, আর যেদিন বাস চলেনি।',
            'description_en' => 'Tickets, costs, what did not add up and days not run, by bus, day, route or conductor.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'transport.city_bus.sheet.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.bus_sheets.report', 'requires_modules' => ['transport.city_bus'], 'offline' => 'none', 'sort' => 64,
        ],
        [
            // Opened from the page of an owner, not listed: its page needs one.
            'key' => 'transport.city_bus.owner_book',
            'label_bn' => 'বাসের মালিকের হিসাব', 'label_en' => 'Account of a bus owner',
            'description_bn' => 'একজন মালিক ভাগে কত পেলেন, কত টাকা নিলেন, কত পাওনা থাকে।',
            'description_en' => 'What one owner got as a share, what was paid, and what is still owed.',
            'kind' => 'document', 'scope' => 'business', 'group' => 'parties',
            'permission' => 'transport.city_bus.share.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['xlsx', 'csv'],
            'requires_modules' => ['transport.city_bus'],
            'route_web' => null, 'offline' => 'none', 'sort' => 65,
        ],
    ],
];
