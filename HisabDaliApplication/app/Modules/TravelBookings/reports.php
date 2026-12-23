<?php

/*
 * M44.03 Bookings by group and money expected by month in the list of
 * reports (module key service.travel). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 27).
 */

$both = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'service.travel.booking.view', 'money_permission' => null,
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['service.travel'], 'offline' => 'none',
];

return [
    'module' => 'service.travel',
    'reports' => [
        [
            'key' => 'service.travel.bookings_by_group',
            'label_bn' => 'গ্রুপ অনুযায়ী বুকিং', 'label_en' => 'Bookings by group',
            'description_bn' => 'কোন গ্রুপে কতজন যাচ্ছেন, মোট কত টাকা, কত জমা হয়েছে আর কত বাকি।',
            'description_en' => 'How many travel in each group, what it comes to, what is paid and what is still to come.',
            'route_web' => 'panel.travel_bookings.report.groups', 'sort' => 66,
        ] + $both,
        [
            'key' => 'service.travel.expected_by_month',
            'label_bn' => 'কোন মাসে কত কিস্তি আসার কথা', 'label_en' => 'Instalments expected by month',
            'description_bn' => 'যাত্রার কিস্তির তারিখ ধরে মাসে মাসে কত টাকা আসার কথা, আর কত দেরি হয়ে আছে।',
            'description_en' => 'What should come in each month by the days of the instalments, and what is late.',
            'route_web' => 'panel.travel_bookings.report.months', 'sort' => 67,
        ] + $both,
    ],
];
