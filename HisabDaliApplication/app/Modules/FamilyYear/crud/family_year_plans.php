<?php

// M53.03 The budget of a year of a family (family_year_plans). Pages /panel/family_year.
// Generated with: php artisan hisab:crud family_year_plans. Changed by hand after that (batch 33; keep when regenerating): Support\YearPlans is the
// only writer; the lines (heading, whose, sum, months, words) and the note go encrypted into data_enc and have no column of their own; the list
// became the page of one year with arrows, the form takes all lines at once and may start from the costs or the plan of the year before; the
// model is App\Modules\FamilyYear\Models\FamilyYearPlan. Only with module M53.

return [
    'model' => 'FamilyYearPlan',
    'table' => 'family_year_plans',
    'route' => 'family_year',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M53.03',
    'permission' => 'home.family.year',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'words' => ['type' => 'text', 'max' => 300, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বছরের বাজেট', 'singular' => 'বছরের বাজেট',
            'fields' => ['starts_on' => 'কোন মাস থেকে বছর শুরু', 'words' => 'মনে রাখার কথা'],
            'help' => ['starts_on' => 'জানুয়ারি, জুলাই বা আপনার সুবিধামতো যেকোনো মাস।'],
        ],
        'en' => [
            'title' => 'Budget of the year', 'singular' => 'Budget of the year',
            'fields' => ['starts_on' => 'The year starts with', 'words' => 'Things to remember'],
            'help' => ['starts_on' => 'January, July or any month that suits you.'],
        ],
    ],

    'examples' => [
        ['starts_on' => '2026-01-01', 'words' => 'নমুনা'],
        ['starts_on' => '2027-01-01', 'words' => 'নমুনা'],
    ],
];
