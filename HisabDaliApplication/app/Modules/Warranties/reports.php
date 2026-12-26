<?php

/*
 * M63.02 Warranties and the work with them in the list of reports (module key commerce.phone_shop). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 38).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.phone_shop'], 'business_types' => ['electronics'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none', 'permission' => 'commerce.phone_shop.warranty.view'];

return [
    'module' => 'commerce.phone_shop',
    'reports' => [
        ['key' => 'commerce.phone_shop.warranties', 'label_bn' => 'ওয়ারেন্টির তালিকা', 'label_en' => 'List of warranties',
            'description_bn' => 'কোন পিসের ওয়ারেন্টি কত তারিখ পর্যন্ত।', 'description_en' => 'Until when the warranty of each piece runs.', 'route_web' => 'panel.warranties.index', 'sort' => 92] + $more,
        ['key' => 'commerce.phone_shop.warranty_claims', 'label_bn' => 'ওয়ারেন্টির কাজ: ব্র্যান্ড ও সেন্টার ধরে', 'label_en' => 'Warranty work by brand and centre',
            'description_bn' => 'কোন ব্র্যান্ডের কত জিনিস এলো, কত দিন লাগল, কী হলো।', 'description_en' => 'How many things came in for each brand, how long it took and how it ended.', 'route_web' => 'panel.warranty_claims.report', 'sort' => 93] + $more,
    ],
    'cards' => [],
];
