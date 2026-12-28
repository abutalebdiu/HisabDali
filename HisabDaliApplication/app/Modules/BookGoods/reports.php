<?php

/*
 * M66.01, M66.02 Books and small goods in the list of reports (module key commerce.book_shop).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 39).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.book_shop'], 'business_types' => ['books'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'commerce.book_shop',
    'reports' => [
        ['key' => 'commerce.book_shop.goods', 'label_bn' => 'বই ও স্টেশনারির তালিকা', 'label_en' => 'List of books and stationery',
            'description_bn' => 'লেখক, প্রকাশক, শ্রেণি আর সংস্করণসহ কোন বই কত আছে, দাম কত।', 'description_en' => 'What is left of each title with author, publisher, class and edition, and its price.',
            'permission' => 'core.inventory.item.view', 'route_web' => 'panel.book_goods.index', 'sort' => 93] + $more,
        ['key' => 'commerce.book_shop.sold', 'label_bn' => 'কোন শ্রেণি আর কোন প্রকাশকের বই কত বিক্রি', 'label_en' => 'Books sold by class and by publisher',
            'description_bn' => 'ফেরত বাদ দিয়ে কত বিক্রি হলো আর কত আছে।', 'description_en' => 'What was sold less what came back, and what is left.',
            'permission' => 'core.sales.sale.view', 'route_web' => 'panel.book_goods.sold', 'sort' => 94] + $more,
        ['key' => 'commerce.book_shop.small_sold', 'label_bn' => 'ছোট পণ্য কোনটা কত বিক্রি', 'label_en' => 'Small goods by number sold',
            'description_bn' => 'কোন ছোট পণ্য কত পিস গেল, কোনটা অনেক দিন পড়ে আছে, কোনটা শেষের দিকে।', 'description_en' => 'How many of each small good were sold, what stands long and what is nearly out.',
            'permission' => 'core.sales.sale.view', 'route_web' => 'panel.small_goods.sold', 'sort' => 95] + $more,
    ],
    'cards' => [],
];
