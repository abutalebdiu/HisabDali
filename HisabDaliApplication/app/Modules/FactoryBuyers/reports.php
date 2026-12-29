<?php

/*
 * M70.05 Orders of buyers of a factory in the list of reports (module key commerce.factory).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 42).
 */

$one = fn (string $key, string $bn, string $en, string $saidBn, string $saidEn, string $route, int $sort) => [
    'key' => $key, 'label_bn' => $bn, 'label_en' => $en, 'description_bn' => $saidBn, 'description_en' => $saidEn, 'route_web' => $route, 'sort' => $sort,
    'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.factory'], 'business_types' => ['factory'],
    'permission' => 'commerce.factory.buyer.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'commerce.factory',
    'reports' => [
        $one('commerce.factory.buyer_orders', 'ক্রেতার অর্ডার', 'Orders of buyers', 'কার অর্ডার কবে দিতে হবে, কত টাকা জমা আর কত বাকি।', 'Whose order is due when, how much is paid and how much is left.', 'panel.factory_buyers.index', 105),
        $one('commerce.factory.buyer_due', 'কবে কী দিতে হবে', 'Deliveries by day', 'দিন ধরে কোন ক্রেতার কোন পণ্য কতটা দেওয়া বাকি।', 'What is still to be delivered to which buyer, by day.', 'panel.factory_buyers.due', 106),
        $one('commerce.factory.buyer_to_make', 'অর্ডারের জন্য কী বানাতে হবে', 'To make for orders', 'পণ্য ধরে অর্ডার, দেওয়া, গুদামে আছে, তৈরি হচ্ছে আর কত কম।', 'By product: ordered, given, in the store, being made and short.', 'panel.factory_buyers.to_make', 107),
        $one('commerce.factory.buyer_summary', 'ক্রেতার অর্ডারের হিসাব', 'Sums of orders of buyers', 'ক্রেতা, পণ্য বা মাস ধরে কত অর্ডার, কত দেওয়া আর কত বাকি।', 'Orders, deliveries and dues by buyer, product or month.', 'panel.factory_buyers.report', 108),
    ],
    'cards' => [],
];
