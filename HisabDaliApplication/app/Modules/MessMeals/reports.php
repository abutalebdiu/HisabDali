<?php

/*
 * M54.02 The meals of a mess in the list of reports. Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 33).
 */

return [
    'module' => 'home.mess',
    'reports' => [
        [
            'key' => 'home.mess.meals', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'মাসের মিল', 'label_en' => 'Meals of a month',
            'description_bn' => 'কে কোন দিন কয় মিল খেয়েছেন, অতিথিসহ, দিন ও সদস্য ধরে।',
            'description_en' => 'Meals of each member by day, with guests.',
            'permission' => 'home.mess.meal.view', 'money_permission' => null, 'export_permission' => 'home.mess.meal.view', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.mess'], 'offline' => 'none', 'route_web' => 'panel.mess_meals.month', 'sort' => 91,
        ],
    ],
];
