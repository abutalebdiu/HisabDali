<?php

/*
 * M42.05 Cosmetics used in a salon in the list of reports (module key service.salon). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 26).
 */

return [
    'module' => 'service.salon',
    'reports' => [
        [
            'key' => 'service.salon.supplies',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['service.salon'],
            'permission' => 'service.salon.supply.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
            'label_bn' => 'সেবায় কসমেটিক্সের ব্যবহার', 'label_en' => 'Cosmetics used on customers',
            'description_bn' => 'কোন পণ্য কত লাগল, কোন সেবায় কত খরচ আর আয়, গড় হিসাবের সাথে মেলে কি না।',
            'description_en' => 'How much of each item was used, what each service cost and brought, and whether it fits the usual quantities.',
            'route_web' => 'panel.salon_supplies.report', 'sort' => 94,
        ],
    ],
    'cards' => [],
];
