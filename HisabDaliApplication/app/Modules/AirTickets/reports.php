<?php

/*
 * M44.04 Air tickets in the list of reports (module key service.travel): what they earned, and the sheet of a supplier.
 * Both show what airlines take, so they hang on service.travel.ticket.cost. Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 27).
 */

$common = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['service.travel'],
    'permission' => 'service.travel.ticket.cost', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'service.travel',
    'reports' => [
        [
            'key' => 'service.travel.ticket_profit',
            'label_bn' => 'এয়ার টিকিটের লাভ', 'label_en' => 'What air tickets earned',
            'description_bn' => 'মাস, এয়ারলাইন বা কে বিক্রি করেছেন, সেই হিসাবে টিকিটের দাম, এয়ারলাইনের পাওনা, ফেরত ও লাভ।',
            'description_en' => 'Prices, what airlines took, refunds and profit by month, airline or who sold.',
            'route_web' => 'panel.air_tickets.report', 'sort' => 96,
        ] + $common,
        [
            'key' => 'service.travel.ticket_supplier',
            'label_bn' => 'টিকিটের সরবরাহকারীর হিসাব', 'label_en' => 'Account with a ticket supplier',
            'description_bn' => 'এয়ারলাইন, কনসোলিডেটর বা BSP: কোন টিকিটে কত, কত ফেরত, কত দেওয়া হয়েছে।',
            'description_en' => 'Airline, consolidator or BSP: each ticket, what came back and what was paid.',
            'route_web' => 'panel.air_tickets.suppliers', 'sort' => 97,
        ] + $common,
    ],
    'cards' => [],
];
