<?php

/*
 * M69.05 The account of online agents in the list of reports (module key service.hotel). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 41).
 */

return [
    'module' => 'service.hotel',
    'reports' => [
        [
            'key' => 'service.hotel.agents',
            'label_bn' => 'অনলাইন এজেন্টের হিসাব', 'label_en' => 'Accounts of online agents',
            'description_bn' => 'কোন এজেন্ট কত কমিশন পাবে, অতিথির কত টাকা তার কাছে, আর মাসের বিবরণ।',
            'description_en' => 'What commission each agent is owed, how much money of guests it holds, and the statement of a month.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'trade',
            'permission' => 'service.hotel.agent.view', 'money_permission' => 'service.hotel.agent.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.hotel_agents.index', 'requires_modules' => ['service.hotel'], 'offline' => 'none', 'sort' => 132,
        ],
    ],
    'cards' => [],
];
