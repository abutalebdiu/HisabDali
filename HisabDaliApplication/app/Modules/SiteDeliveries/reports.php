<?php

/*
 * M64.03 Deliveries to sites in the list of reports (module key commerce.hardware).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 38).
 */

return [
    'module' => 'commerce.hardware',
    'reports' => [
        ['key' => 'commerce.hardware.site_deliveries', 'label_bn' => 'সাইটে ডেলিভারি ও গাড়ি ভাড়া', 'label_en' => 'Deliveries to sites and vehicle hire',
            'description_bn' => 'কোন দিন কোন সাইটে কী গেল, কোন গাড়িতে, ভাড়া কত দিলেন আর গ্রাহকের কাছ থেকে কত নিলেন।', 'description_en' => 'What went to which site on which day and vehicle, the hire you paid and what customers were charged for it.',
            'permission' => 'commerce.hardware.delivery.view', 'route_web' => 'panel.site_deliveries.report', 'sort' => 94,
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.hardware'], 'business_types' => ['hardware'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'],
    ],
    'cards' => [],
];
