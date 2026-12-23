<?php

/*
 * M45.05 Reports of a contractor's bills in the list of reports (module key
 * service.contractor). Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Added by hand (batch 28).
 */

$same = [
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'service.contractor.bill.view', 'money_permission' => null,
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['service.contractor'], 'offline' => 'none',
];

return [
    'module' => 'service.contractor',
    'reports' => [
        [
            'key' => 'service.contractor.bills',
            'label_bn' => 'পাস হওয়া চলতি বিল', 'label_en' => 'Running bills passed',
            'description_bn' => 'কোন সময়ে কোন প্রকল্পের কত টাকার বিল পাস হয়েছে, কত আটকে রেখেছে আর কত বাকি।',
            'description_en' => 'Which bills were passed in a time, what was kept back and what is still to come.',
            'route_web' => 'panel.con_bills.report', 'sort' => 74,
        ] + $same,
        [
            'key' => 'service.contractor.client_dues',
            'label_bn' => 'ক্লায়েন্টদের কাছে বিলের বাকি', 'label_en' => 'Bills clients still owe',
            'description_bn' => 'কার কাছে কোন বিলের কত টাকা কত দিন ধরে বাকি।',
            'description_en' => 'Who owes what for which bill, and since how many days.',
            'route_web' => 'panel.con_bills.dues', 'sort' => 75,
        ] + $same,
        [
            'key' => 'service.contractor.held',
            'label_bn' => 'আটকে থাকা টাকা ও জামানত', 'label_en' => 'Retention and securities',
            'description_bn' => 'কোন ক্লায়েন্টের কাছে কত জামানত আটকে আছে আর কবে ফেরত পাওয়ার কথা।',
            'description_en' => 'What clients hold as retention and security, and when it should come back.',
            'route_web' => 'panel.con_bills.securities', 'sort' => 76,
        ] + $same,
        [
            'key' => 'service.contractor.deductions',
            'label_bn' => 'বিল থেকে কাটা VAT ও আয়কর', 'label_en' => 'VAT and income tax taken off bills',
            'description_bn' => 'ক্লায়েন্ট কত কেটেছেন, কাগজের নম্বর আর কোন কাগজ এখনো পাওয়া যায়নি; অর্থবছর ধরে, হিসাবরক্ষকের জন্য।',
            'description_en' => 'What clients took off, the numbers of the papers and which are missing; by fiscal year, for the accountant.',
            'route_web' => 'panel.con_bills.deductions', 'sort' => 77,
        ] + $same,
    ],
];
