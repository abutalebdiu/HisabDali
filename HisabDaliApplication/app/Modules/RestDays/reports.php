<?php

use App\Modules\RestDays\Support\RestCard;

/* M82.05 Close of the day of a restaurant in the list of reports, and the card of the first page. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 46). */
return [
    'module' => 'service.restaurant',
    'reports' => [[
        'module' => 'service.restaurant', 'key' => 'service.restaurant.day', 'label_bn' => 'দিন শেষের হিসাব', 'label_en' => 'Close of the day', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
        'description_bn' => 'বিক্রি, ছাড়, সার্ভিস চার্জ, VAT, খরচ বাদে কত থাকল আর ওয়েটার ধরে বিক্রি। মাস বাছলে দিন ধরে।', 'description_en' => 'Sales, discount, service charge, VAT, what is left, sales by waiter. A month shows day by day.',
        'permission' => 'service.restaurant.report.view', 'money_permission' => 'service.restaurant.report.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.rest_day.index',
        'requires_modules' => ['service.restaurant'], 'business_types' => ['restaurant'], 'offline' => 'none', 'sort' => 62,
    ]],
    'cards' => [[
        'module' => 'service.restaurant', 'key' => 'service.restaurant.day_card', 'label_bn' => 'আজকের রেস্টুরেন্ট', 'label_en' => 'The restaurant today', 'permission' => 'service.restaurant.order.view', 'money_permission' => 'service.restaurant.report.view', 'requires_modules' => ['service.restaurant'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 4, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.rest_orders.index', 'sort' => 1, 'provider' => RestCard::class,
    ]],
];
