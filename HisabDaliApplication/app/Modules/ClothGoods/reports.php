<?php

/*
 * M62.01 Clothes with sizes, and what was sold of them, in the list of reports (module key commerce.tailoring).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 37).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.tailoring'], 'business_types' => ['clothing'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'commerce.tailoring',
    'reports' => [
        ['key' => 'commerce.tailoring.cloth_goods', 'label_bn' => 'কাপড়ের তালিকা, সাইজ ও রং ধরে', 'label_en' => 'Clothes by size and colour',
            'description_bn' => 'কোন কাপড়ের কোন সাইজ আর রং কত আছে, দাম কত।', 'description_en' => 'What is left of each size and colour, and its price.',
            'permission' => 'core.inventory.item.view', 'route_web' => 'panel.cloth_goods.index', 'sort' => 83] + $more,
        ['key' => 'commerce.tailoring.cloth_sold', 'label_bn' => 'কোন সাইজ, রং আর ডিজাইন কত বিক্রি', 'label_en' => 'Sold by size, colour and design',
            'description_bn' => 'ফেরত বাদ দিয়ে কত বিক্রি হলো, কী পড়ে আছে, কী আবার কিনতে হতে পারে।', 'description_en' => 'What was sold less what came back, what stands long and what may have to be bought again.',
            'permission' => 'core.sales.sale.view', 'route_web' => 'panel.cloth_goods.sold', 'sort' => 84] + $more,
    ],
    'cards' => [],
];
