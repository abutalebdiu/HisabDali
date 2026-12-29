<?php

/*
 * M68.05 Things lent for rent in the list of reports (module key
 * service.events). Read by App\Modules\Reports\Support\ReportRegistry. Added
 * by hand (batch 41).
 */

return [
    'module' => 'service.events',
    'reports' => [
        [
            'key' => 'service.events.hires',
            'label_bn' => 'জিনিস ভাড়ায় দেওয়া: কতবার, ভাড়া, ভাঙা', 'label_en' => 'Things lent for rent: how often, rent, broken',
            'description_bn' => 'মাস ধরে বা জিনিস ধরে কতবার ভাড়ায় গেছে, কত ভাড়া, কয়টা ভেঙেছে আর কয়টা পাওয়া যায়নি।',
            'description_en' => 'By month or by thing: how often it was lent, the rent, how many were broken or missing.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'service.events.hire.view', 'money_permission' => 'service.events.hire.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.gear_hires.report', 'requires_modules' => ['service.events'], 'offline' => 'none', 'sort' => 69,
        ],
    ],
    'cards' => [],
];
