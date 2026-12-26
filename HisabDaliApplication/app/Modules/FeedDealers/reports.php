<?php

/*
 * M57.06 The account with a feed dealer in the list of reports (module key agri.livestock).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 35).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.dealer',
            'label_bn' => 'ফিড ডিলারের হিসাব', 'label_en' => 'Accounts with feed dealers',
            'description_bn' => 'কোন ডিলারের কাছে মালের বাকি ও দাদন কত, তিনি মুরগির দাম কত দেবেন, দিনে দিনে কী হলো।',
            'description_en' => 'Goods on credit and dadon of each dealer, what they owe for birds, and what happened day by day.',
            'route_web' => 'panel.feed_dealers.index', 'sort' => 77,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock'], 'business_types' => ['poultry'],
            'permission' => 'agri.livestock.dealer.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
