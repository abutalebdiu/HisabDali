<?php

/*
 * M70.02 What a factory made and spoilt in the list of reports (module key commerce.factory). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 41).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.factory'], 'business_types' => ['factory'], 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'offline' => 'none'];

return [
    'module' => 'commerce.factory',
    'reports' => [
        ['key' => 'commerce.factory.production', 'label_bn' => 'উৎপাদনের হিসাব', 'label_en' => 'Production',
            'description_bn' => 'কোন পণ্য কত বানানোর কথা ছিল, কত তৈরি হলো, কত নষ্ট হলো আর কত কাঁচামাল লাগল।', 'description_en' => 'What was planned, made and spoilt of each product, and the materials used.',
            'route_web' => 'panel.factory_orders.report', 'permission' => 'commerce.factory.order.view', 'formats' => ['pdf', 'xlsx'], 'sort' => 100] + $more,
        ['key' => 'commerce.factory.needs', 'label_bn' => 'উৎপাদনে কী কী লাগবে', 'label_en' => 'Materials needed',
            'description_bn' => 'সব খোলা অর্ডার মিলিয়ে কোন কাঁচামাল কত লাগবে, কত আছে আর কত কম।', 'description_en' => 'For all open orders together: each material needed, in store and short.',
            'route_web' => 'panel.factory_orders.needs', 'permission' => 'commerce.factory.bom.view', 'formats' => ['pdf'], 'sort' => 101] + $more,
    ],
    'cards' => [],
];
