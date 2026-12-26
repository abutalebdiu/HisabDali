<?php

/*
 * M62.04 Wages of tailors by the piece in the list of reports (module key
 * commerce.tailoring). Read by App\Modules\Reports\Support\ReportRegistry.
 * Added by hand (batch 38).
 */

return [
    'module' => 'commerce.tailoring',
    'reports' => [
        [
            'key' => 'commerce.tailoring.wages',
            'label_bn' => 'দর্জির মজুরি ও সেলাইয়ের আয়', 'label_en' => 'Wages of tailors and sewing income',
            'description_bn' => 'দর্জি, পোশাক ও দিন ধরে কত কাপড়, কত মজুরি, আর সেই কাপড়ে সেলাইয়ের আয় কত।',
            'description_en' => 'By tailor, garment and day: pieces, wages and what the same pieces brought in.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.tailoring.wage.view', 'money_permission' => 'commerce.tailoring.wage.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.tailor_wages.report', 'requires_modules' => ['commerce.tailoring'], 'offline' => 'none', 'sort' => 67,
        ],
    ],
    'cards' => [],
];
