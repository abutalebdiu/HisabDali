<?php

/*
 * M62.03 Orders of a tailor by day, by clothes and by state in the list of
 * reports (module key commerce.tailoring). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 37).
 */

return [
    'module' => 'commerce.tailoring',
    'reports' => [
        [
            'key' => 'commerce.tailoring.orders',
            'label_bn' => 'দর্জির কাজ: অর্ডার, ডেলিভারি ও আয়', 'label_en' => 'Tailoring: orders, deliveries and income',
            'description_bn' => 'দিন, পোশাক ও অবস্থা ধরে কত অর্ডার এলো, কত কাপড় দেওয়া হলো, সেলাইয়ের আয় আর বাকি।',
            'description_en' => 'By day, garment and state: orders taken, pieces handed over, sewing income and what is owed.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.tailoring.order.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.tailor_orders.report', 'requires_modules' => ['commerce.tailoring'], 'offline' => 'none', 'sort' => 66,
        ],
    ],
    'cards' => [],
];
