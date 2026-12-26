<?php

/*
 * M63.01 Goods by IMEI or serial in the list of reports (module key commerce.phone_shop). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 38).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.phone_shop'], 'business_types' => ['electronics'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'commerce.phone_shop',
    'reports' => [
        ['key' => 'commerce.phone_shop.serials', 'label_bn' => 'IMEI ও সিরিয়ালের তালিকা', 'label_en' => 'List of IMEI and serial numbers',
            'description_bn' => 'কোন পিস কোন কেনায় এলো, এখন কোথায়, কোন মেমোতে বিক্রি।', 'description_en' => 'Which purchase each piece came with, where it is now and on which memo it was sold.',
            'permission' => 'core.inventory.item.view', 'route_web' => 'panel.serials.index', 'sort' => 90] + $more,
        ['key' => 'commerce.phone_shop.serial_count', 'label_bn' => 'মজুদ আর নম্বর মিলিয়ে দেখা', 'label_en' => 'Stock beside the numbers',
            'description_bn' => 'কোন পণ্যের মজুদ কত, নম্বর লেখা আছে কত পিসের।', 'description_en' => 'How many pieces of each good are in stock, and how many have a number written.',
            'permission' => 'core.inventory.stock.view', 'route_web' => 'panel.serials.count', 'sort' => 91] + $more,
    ],
    'cards' => [],
];
