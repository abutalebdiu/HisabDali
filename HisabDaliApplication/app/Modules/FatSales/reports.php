<?php

/*
 * M59.04 Sales of fattened animals in the list of reports (module key agri.livestock).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 36).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.fat_sales',
            'label_bn' => 'মোটাতাজা পশু বিক্রি', 'label_en' => 'Sales of fattened animals',
            'description_bn' => 'কোন দিন কোন পশু কোথায় কার কাছে কত দামে গেল, বায়না, পাওয়া টাকা ও বাকি।',
            'description_en' => 'Which animal went when, where and to whom, the price, the advance, the money taken and what is owed.',
            'route_web' => 'panel.fat_sales.index', 'sort' => 78,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['cattle'],
            'permission' => 'agri.livestock.money.create', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
