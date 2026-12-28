<?php

/*
 * M66.03 Schools in the list of reports (module key commerce.book_shop).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 39).
 */

$one = fn (string $key, string $bn, string $en, string $saidBn, string $saidEn, string $route, int $sort) => [
    'key' => $key, 'label_bn' => $bn, 'label_en' => $en, 'description_bn' => $saidBn, 'description_en' => $saidEn, 'route_web' => $route, 'sort' => $sort,
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['commerce.book_shop'], 'business_types' => ['books'],
    'permission' => 'commerce.book_shop.school.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'commerce.book_shop',
    'reports' => [
        $one('commerce.book_shop.school_dues', 'কোন স্কুলে কত বাকি', 'Dues of schools', 'স্কুল ধরে বাকি, কোন বিল কত দিনের আর সময় পেরিয়েছে কত টাকা।', 'What each school owes, how old the bills are and how much is over its days to pay.', 'panel.schools.index', 94),
        $one('commerce.book_shop.school_statement', 'এক স্কুলের হিসাব', 'Statement of a school', 'বিল, ফেরত ও টাকা দিনে দিনে, প্রতিবারের পরে কত বাকি।', 'Bills, returns and money by day, and what was owed after each.', 'panel.schools.statements', 95),
        $one('commerce.book_shop.school_orders', 'স্কুলের অর্ডার', 'Orders of schools', 'কোন অর্ডার কবে লাগবে, কত দেওয়া হয়েছে, বিল, টাকা আর বাকি।', 'When each order is needed, what was delivered, billed, paid and is owed.', 'panel.school_orders.index', 96),
        $one('commerce.book_shop.school_to_buy', 'স্কুলের অর্ডারের জন্য কী কিনতে হবে', 'What to buy for orders of schools', 'দোকানে যা আছে তার চেয়ে যত বেশি লাগবে, প্রকাশক ধরে।', 'What is needed beyond what is in the shop, by publisher.', 'panel.school_orders.to_buy', 97),
        $one('commerce.book_shop.school_summary', 'স্কুল, শ্রেণি ও প্রকাশক ধরে অর্ডার', 'Orders by school, class and publisher', 'এক সময়ে কত অর্ডার হয়েছে আর কত বিল হয়েছে।', 'What was ordered and billed in a period.', 'panel.school_orders.report', 98),
    ],
    'cards' => [],
];
