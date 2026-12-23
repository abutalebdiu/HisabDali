<?php

/*
 * M43.03 The work of a laundry by day, by step and by member in the list of
 * reports (module key service.laundry). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 27).
 */

return [
    'module' => 'service.laundry',
    'reports' => [
        [
            'key' => 'service.laundry.work',
            'label_bn' => 'লন্ড্রির কাজ: কত হলো, সময়মতো কি না', 'label_en' => 'Laundry work: how much and in time or not',
            'description_bn' => 'দিন ধরে অর্ডার ও কাপড়, সময়মতো তৈরি কি না, এখন কোন ধাপে কত, আর কে কত কাপড় এগিয়েছেন।',
            'description_en' => 'Orders and pieces by day, ready in time or late, how many are at which step now, and what each member moved on.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'service.laundry.order.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.laundry_work.report', 'requires_modules' => ['service.laundry'], 'offline' => 'none', 'sort' => 65,
        ],
    ],
    'cards' => [],
];
