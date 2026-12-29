<?php

/*
 * M67.03 Orders for events in the list of reports (module key commerce.bakery).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 40).
 */

$one = fn (string $key, string $bn, string $en, string $saidBn, string $saidEn, string $route, int $sort) => [
    'key' => $key, 'label_bn' => $bn, 'label_en' => $en, 'description_bn' => $saidBn, 'description_en' => $saidEn, 'route_web' => $route, 'sort' => $sort,
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.bakery'], 'business_types' => ['bakery'],
    'permission' => 'commerce.bakery.order.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'commerce.bakery',
    'reports' => [
        $one('commerce.bakery.event_orders', 'অনুষ্ঠানের অর্ডার', 'Orders for events', 'কোন অর্ডার কবে লাগবে, কত টাকা জমা আর কত বাকি।', 'Which order is needed when, how much is paid and how much is left.', 'panel.bake_orders.index', 97),
        $one('commerce.bakery.event_to_make', 'অর্ডারের জন্য কী বানাতে হবে', 'To make for orders', 'দিন ধরে কোন পণ্য কত লাগবে, আর এখন কত আছে।', 'How much of which good is needed by day, and what is there now.', 'panel.bake_orders.to_make', 98),
        $one('commerce.bakery.event_summary', 'অনুষ্ঠানের অর্ডারের হিসাব', 'Sums of orders for events', 'মাস বা অনুষ্ঠান ধরে কত অর্ডার, কত টাকা।', 'How many orders and how much money by month or occasion.', 'panel.bake_orders.report', 99),
    ],
];
