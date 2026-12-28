<?php

/*
 * M64.05 Quotations for big orders in the list of reports (module key commerce.hardware).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 39).
 */

return [
    'module' => 'commerce.hardware',
    'reports' => [
        ['key' => 'commerce.hardware.build_quotes', 'label_bn' => 'বড় অর্ডারের কোটেশন', 'label_en' => 'Quotations for big orders',
            'description_bn' => 'কোন দিন কাকে কত টাকার কোটেশন দিলেন, কোনটা হলো, কোনটা হলো না আর কেন।', 'description_en' => 'Which quotations you gave to whom, which were won, which were not and why.',
            'permission' => 'core.sales.quotation.view', 'route_web' => 'panel.build_quotes.report', 'sort' => 96,
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.hardware'], 'business_types' => ['hardware'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'],
    ],
    'cards' => [],
];
