<?php

/*
 * M83.01 The medicines of a pharmacy in the list of reports (module key commerce.pharmacy). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 46).
 */

return [
    'module' => 'commerce.pharmacy',
    'reports' => [
        ['key' => 'commerce.pharmacy.goods', 'label_bn' => 'ওষুধের তালিকা', 'label_en' => 'List of medicines',
            'description_bn' => 'কোন ওষুধ কত আছে, জেনেরিক, কোম্পানি, কোন তাকে, কাছের মেয়াদ আর পিস, পাতা ও বক্সের দাম।', 'description_en' => 'How much there is of each medicine, its generic, company, shelf, nearest expiry, and price by piece, strip and box.',
            'route_web' => 'panel.med_goods.index', 'sort' => 83, 'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.pharmacy'], 'business_types' => ['pharmacy'], 'permission' => 'core.inventory.item.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'],
    ],
    'cards' => [],
];
