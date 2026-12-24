<?php

/*
 * M52.06 The month, the year and the wealth of a home in the list of reports (module key home.personal). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 32).
 */

$same = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['home.personal'],
    'permission' => 'home.personal.report.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export',
    'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none',
];

return [
    'module' => 'home.personal',
    'reports' => [
        [
            'key' => 'home.personal.month_report',
            'label_bn' => 'মাসের হিসাব', 'label_en' => 'The month',
            'description_bn' => 'এ মাসে কত এল, কত গেল, কোন খাতে কত আর কোথায় কত আছে; আগের মাস ও বাজেটের পাশে।',
            'description_en' => 'What came in this month, what went out, on what, and how much is where; beside last month and the budget.',
            'route_web' => 'panel.home_reports.index', 'sort' => 1,
        ] + $same,
        [
            'key' => 'home.personal.year_report',
            'label_bn' => 'বছরের হিসাব', 'label_en' => 'The year',
            'description_bn' => 'বারো মাস পাশাপাশি আর খাত ধরে সারা বছর; জানুয়ারি বা জুলাই থেকে।',
            'description_en' => 'Twelve months side by side and the whole year by heading; from January or from July.',
            'route_web' => 'panel.home_reports.year', 'sort' => 2,
        ] + $same,
        [
            'key' => 'home.personal.wealth',
            'label_bn' => 'আমার যা আছে আর যা দেনা', 'label_en' => 'What I have and what I owe',
            'description_bn' => 'যেকোনো দিনে হাতে, ব্যাংকে, সঞ্চয়ে আর ধার দেওয়া কত; আর কার কাছে কত দেনা।',
            'description_en' => 'On any day: what is in hand, in the bank, in savings and lent, and what is owed.',
            'route_web' => 'panel.home_reports.wealth', 'sort' => 3,
        ] + $same,
    ],
    'cards' => [],
];
