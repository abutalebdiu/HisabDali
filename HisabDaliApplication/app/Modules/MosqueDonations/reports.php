<?php

/*
 * M48.02 Reports on what was given to a mosque, in the list of reports
 * (module key community.mosque). Read by App\Modules\Reports\Support\
 * ReportRegistry with every other module's reports.php. Added by hand (batch 30).
 */

return [
    'module' => 'community.mosque',
    'reports' => [
        [
            'key' => 'community.mosque.donations',
            'label_bn' => 'দান ও চাঁদার হিসাব', 'label_en' => 'Donations and subscriptions',
            'description_bn' => 'দান, মাসিক চাঁদা, দানবাক্স, যাকাত ও ফিতরা: মাস, ধরন, ফান্ড বা অ্যাকাউন্ট ধরে।',
            'description_en' => 'Donations, subscriptions, boxes, zakat and fitra: by month, kind, fund or account.',
            'route_web' => 'panel.mosque_donations.reports', 'sort' => 90,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.mosque.donation.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.mosque'], 'offline' => 'none',
        ],
        [
            'key' => 'community.mosque.donors',
            'label_bn' => 'কে কত দিয়েছেন', 'label_en' => 'Given by whom',
            'description_bn' => 'দাতা ধরে দান, চাঁদা, যাকাত ও ফিতরার যোগফল। কমিটির নিজের জন্য, বাইরে দেখানোর জন্য নয়।',
            'description_en' => 'Donations, subscriptions, zakat and fitra of each donor. For the committee itself, not to be shown outside.',
            'route_web' => 'panel.mosque_donations.reports.donors', 'sort' => 91,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.mosque.donation.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.mosque'], 'offline' => 'none',
        ],
    ],
];
