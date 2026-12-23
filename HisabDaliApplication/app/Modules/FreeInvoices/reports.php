<?php

/*
 * M47.02 Reports of a freelancer's invoices in the list of reports (module
 * key service.freelance). Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Added by hand (batch 29).
 */

$same = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'service.freelance.invoice.view', 'money_permission' => null,
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['service.freelance'], 'offline' => 'none',
];

return [
    'module' => 'service.freelance',
    'reports' => [
        [
            'key' => 'service.freelance.client_dues',
            'label_bn' => 'ক্লায়েন্টদের কাছে ইনভয়েসের বাকি', 'label_en' => 'Invoices clients still owe',
            'description_bn' => 'কার কাছে কোন ইনভয়েসের কত বাকি, তাঁর মুদ্রায় ও টাকায়, শেষ তারিখ কত দিন পার।',
            'description_en' => 'Who owes what on which invoice, in his currency and in taka, and how many days it is late.',
            'route_web' => 'panel.free_invoices.dues', 'sort' => 80,
        ] + $same,
        [
            'key' => 'service.freelance.invoices',
            'label_bn' => 'প্রকল্পের ইনভয়েসের তালিকা', 'label_en' => 'Invoices of projects',
            'description_bn' => 'কোন সময়ে কাকে কত টাকার ইনভয়েস দেওয়া হয়েছে, কোন দরে, আর কত বাকি।',
            'description_en' => 'Which invoices were issued in a time, at which rate, and what is still to come.',
            'route_web' => 'panel.free_invoices.report', 'sort' => 81,
        ] + $same,
    ],
];
