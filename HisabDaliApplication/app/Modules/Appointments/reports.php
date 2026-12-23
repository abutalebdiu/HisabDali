<?php

/*
 * M42.02 Visits of a salon by hour, weekday, staff and service in the list of
 * reports (module key service.salon). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 26).
 */

return [
    'module' => 'service.salon',
    'reports' => [
        [
            'key' => 'service.salon.visits',
            'label_bn' => 'অ্যাপয়েন্টমেন্ট: কখন কত জন আসেন', 'label_en' => 'Appointments: how many people come when',
            'description_bn' => 'ঘণ্টা, বার, কর্মী বা সেবা ধরে কত জন এলেন, আর বুকিং দিয়ে কত জন আসেননি।',
            'description_en' => 'Visits by hour, weekday, staff or service, and how many booked and did not come.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'service.salon.appointment.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.appointments.report', 'requires_modules' => ['service.salon'], 'offline' => 'none', 'sort' => 64,
        ],
    ],
    'cards' => [],
];
