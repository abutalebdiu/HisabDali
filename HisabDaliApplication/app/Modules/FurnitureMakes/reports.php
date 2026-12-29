<?php

/*
 * M71.02 Wood in and out, what was made and what orders used in the list of reports (module key commerce.furniture). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 42).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.furniture'], 'business_types' => ['furniture'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'offline' => 'none'];

return [
    'module' => 'commerce.furniture',
    'reports' => [
        ['key' => 'commerce.furniture.wood', 'label_bn' => 'কাঠের হিসাব ও বানানো ফার্নিচার', 'label_en' => 'Wood, and furniture made',
            'description_bn' => 'কোন কাঠ কত ঘনফুট এলো আর গেল, শোরুমের জন্য কী তৈরি হলো আর অর্ডারে কী মাল লাগল।', 'description_en' => 'Cubic feet of each kind of wood in and out, what was made for the showroom and what orders used.',
            'route_web' => 'panel.furniture_makes.report', 'permission' => 'commerce.furniture.make.view', 'formats' => ['pdf', 'xlsx'], 'sort' => 110] + $more,
    ],
    'cards' => [],
];
