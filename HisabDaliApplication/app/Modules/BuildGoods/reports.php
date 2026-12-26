<?php

/*
 * M64.01 The stock of building materials in the list of reports (module key commerce.hardware).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 38).
 */

return [
    'module' => 'commerce.hardware',
    'reports' => [
        ['key' => 'commerce.hardware.build_goods', 'label_bn' => 'নির্মাণ সামগ্রীর মজুদ, টন ও হাজার ধরে', 'label_en' => 'Stock of building materials in tons and thousands',
            'description_bn' => 'কোন মাল কত টন, বস্তা, হাজার বা ফুট আছে, আর দাম কত।', 'description_en' => 'How many tons, bags, thousands or feet are left of each, and the price.',
            'permission' => 'core.inventory.item.view', 'route_web' => 'panel.build_goods.index', 'sort' => 90,
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.hardware'], 'business_types' => ['hardware'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'],
    ],
    'cards' => [],
];
