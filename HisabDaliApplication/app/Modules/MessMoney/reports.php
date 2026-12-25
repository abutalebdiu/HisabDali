<?php

/*
 * M54.03, M54.05 The costs of a mess and the account of everybody in the list
 * of reports. Read by App\Modules\Reports\Support\ReportRegistry with every
 * other module's reports.php. Added by hand (batch 33).
 */

return [
    'module' => 'home.mess',
    'reports' => [
        [
            'key' => 'home.mess.costs', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'মেসের খরচ', 'label_en' => 'Costs of the mess',
            'description_bn' => 'মাস ধরে কোন খাতে কত খরচ আর কে কত টাকার বাজার করলেন।',
            'description_en' => 'Costs of a month by heading, and who shopped for how much.',
            'permission' => 'home.mess.cost.view', 'money_permission' => null, 'export_permission' => 'home.mess.cost.view', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.mess'], 'offline' => 'none', 'route_web' => 'panel.mess_costs.index', 'sort' => 91,
        ],
        [
            'key' => 'home.mess.accounts', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'মিল রেট ও সবার হিসাব', 'label_en' => 'Meal rate and accounts of the mess',
            'description_bn' => 'মাসের মিল রেট, প্রত্যেকের ভাগ, জমা আর কে পাবেন বা কাকে দিতে হবে।',
            'description_en' => 'Meal rate of a month, the part of each member, money given and who gets or owes.',
            'permission' => 'home.mess.account.view', 'money_permission' => null, 'export_permission' => 'home.mess.account.view', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.mess'], 'offline' => 'none', 'route_web' => 'panel.mess_rate.index', 'sort' => 92,
        ],
    ],
];
