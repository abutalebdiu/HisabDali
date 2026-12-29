<?php

/*
 * M69.04 Bills of guests in the list of reports (module key service.hotel):
 * for who may see what a guest owes. Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 41).
 */

use App\Modules\HotelBills\Support\HotelTodayCard;

return [
    'module' => 'service.hotel',
    'reports' => [
        [
            'key' => 'service.hotel.bills',
            'label_bn' => 'হোটেল: অতিথির বিল, পাওয়া টাকা ও বাকি', 'label_en' => 'Hotel: bills of guests, money received and owed',
            'description_bn' => 'যে মাসে অতিথি এসেছেন, সেই মাস ধরে রুম, খাবার ও সেবার বিল, কত পাওয়া গেছে আর কত বাকি।',
            'description_en' => 'By the month the guests came: rooms, food and services, what was billed, received and is owed.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'service.hotel.bill.view', 'money_permission' => 'service.hotel.bill.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.hotel_bills.report', 'requires_modules' => ['service.hotel'], 'offline' => 'none', 'sort' => 69,
        ],
    ],
    'cards' => [
        [
            'key' => 'service.hotel.today', 'label_bn' => 'আজ হোটেলে', 'label_en' => 'In the hotel today', 'kind' => 'card', 'scope' => 'business', 'requires_modules' => ['service.hotel'], 'business_types' => ['hotel'], 'permission' => 'service.hotel.booking.view', 'money_permission' => null,
            'widget' => 'totals', 'period_aware' => false, 'max_rows' => 3, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.hotel_stays.index', 'provider' => HotelTodayCard::class, 'sort' => 5,
        ],
    ],
];
