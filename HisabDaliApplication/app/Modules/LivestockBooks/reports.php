<?php

/*
 * M30.02 Cost and profit of animals, batches and ponds in the list of reports (module key agri.livestock).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 25).
 */

return [
    'module' => 'agri.livestock',
    'reports' => [
        [
            'key' => 'agri.livestock.profit',
            'label_bn' => 'পশু ও মাছের লাভ-খরচ', 'label_en' => 'Cost and profit of animals and fish',
            'description_bn' => 'কোন পশু, ব্যাচ বা পুকুরে কেনা, খাবার ও চিকিৎসায় কত গেল, কত বিক্রি হলো, কত থাকল।',
            'description_en' => 'What buying, feed and treatment of each animal, batch or pond cost, what was sold, and what is left.',
            'route_web' => 'panel.livestock_books.index', 'sort' => 75,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.livestock', 'agri.fish'], // batch 35: only with M30 itself; a poultry or dairy farm has its own
            'permission' => 'agri.livestock.profit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
            'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
        ],
    ],
    'cards' => [],
];
