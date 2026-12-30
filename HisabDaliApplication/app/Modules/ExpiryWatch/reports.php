<?php

/*
 * M60.04 What is out of date or soon will be, in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. The card of the dashboard is the common one of the lots (core.inventory.lot_expiry). Added by hand (batch 37).
 */

return [
    'module' => 'commerce.feed_shop',
    'reports' => [
        ['key' => 'commerce.feed_shop.expiry', 'label_bn' => 'মেয়াদ শেষ ও শেষের পথে', 'label_en' => 'Out of date and soon to be',
            'description_bn' => 'কোন লটের মেয়াদ শেষ বা ৩০, ৬০, ৯০ দিনের মধ্যে শেষ হবে, কতটা আছে আর কোথা থেকে কেনা।', 'description_en' => 'Lots that are out of date or will be within 30, 60 or 90 days, how much is left and where they were bought.',
            'route_web' => 'panel.expiry_watch.index', 'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.feed_shop'], 'business_types' => ['feed', 'vet', 'pharmacy'], 'permission' => 'core.inventory.lot.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none', 'sort' => 84],
    ],
    'cards' => [],
];
