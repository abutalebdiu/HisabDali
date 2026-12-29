<?php

/*
 * M68.03 Events in numbers in the list of reports (module key service.events):
 * for who may see the money of a booking. Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 40).
 */

return [
    'module' => 'service.events',
    'reports' => [
        [
            'key' => 'service.events.money',
            'label_bn' => 'অনুষ্ঠান: বুকিং, বিল, পাওয়া টাকা ও বাকি', 'label_en' => 'Events: bookings, bills, money received and owed',
            'description_bn' => 'মাস, উপলক্ষ ও জায়গা ধরে কয়টা অনুষ্ঠান, কত টাকার বুকিং ও বিল, কত পাওয়া গেছে আর কত বাকি।',
            'description_en' => 'By month, occasion and place: events, what was agreed and billed, what was received and what is owed.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'service.events.money.view', 'money_permission' => 'service.events.money.view',
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.event_money.report', 'requires_modules' => ['service.events'], 'offline' => 'none', 'sort' => 68,
        ],
    ],
    'cards' => [],
];
