<?php

/*
 * M72.03 Money given ahead at a brick kiln in the list of reports (module key
 * commerce.brick). Read by App\Modules\Reports\Support\ReportRegistry. Added
 * by hand (batch 42).
 */

return [
    'module' => 'commerce.brick',
    'reports' => [
        [
            'key' => 'commerce.brick.dadons',
            'label_bn' => 'ভাটার দাদন', 'label_en' => 'Money given ahead at the kiln',
            'description_bn' => 'মানুষ, মৌসুম ও মাস ধরে কত দাদন দেওয়া, মজুরি থেকে কাটা, ফেরত ও বাকি।',
            'description_en' => 'By person, season and month: money given ahead, taken off wages, given back and left.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.brick.dadon.view', 'money_permission' => 'commerce.brick.dadon.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.brick_dadons.report', 'requires_modules' => ['commerce.brick'], 'offline' => 'none', 'sort' => 72,
        ],
    ],
    'cards' => [],
];
