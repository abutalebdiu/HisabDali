<?php

/*
 * M66.04 The season of a book shop and returns to publishers in the list of reports (module key commerce.book_shop).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 40).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.book_shop'], 'business_types' => ['books'], 'permission' => 'commerce.book_shop.season.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'commerce.book_shop',
    'reports' => [
        ['key' => 'commerce.book_shop.season', 'label_bn' => 'মৌসুমে কত কেনা, বিক্রি আর বাকি আছে', 'label_en' => 'Bought, sold and left in a season',
            'description_bn' => 'বছরের শুরুর মৌসুমে কোন বই কত কেনা হলো, কত বিক্রি হলো আর কত রয়ে গেল।', 'description_en' => 'What was bought and sold of each title in the season, and what is left.', 'route_web' => 'panel.book_seasons.index', 'sort' => 101] + $more,
        ['key' => 'commerce.book_shop.season_to_buy', 'label_bn' => 'মৌসুমের জন্য কী কিনতে হবে', 'label_en' => 'What to order for a season',
            'description_bn' => 'প্রকাশক ধরে অর্ডারের তালিকা: ধরা পরিমাণ আর স্কুলের অর্ডার থেকে হাতে যা আছে তা বাদ।', 'description_en' => 'By publisher: the plan and orders of schools less what is on hand.', 'route_web' => 'panel.book_seasons.orders', 'sort' => 102] + $more,
        ['key' => 'commerce.book_shop.publishers', 'label_bn' => 'প্রকাশক ধরে কেনা, বিক্রি ও ফেরত', 'label_en' => 'Bought, sold and sent back by publisher',
            'description_bn' => 'কোন প্রকাশকের বই কত কেনা, কত বিক্রি, কত ফেরত আর কত আছে।', 'description_en' => 'What was bought, sold and sent back of each publisher, and what is left.', 'route_web' => 'panel.publisher_returns.report', 'sort' => 103] + $more,
    ],
    'cards' => [],
];
