<?php

/*
 * M47.03 The report of marketplace and withdrawal fees in the list of
 * reports (module key service.freelance). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 29).
 */

return [
    'module' => 'service.freelance',
    'reports' => [
        [
            'key' => 'service.freelance.fees',
            'label_bn' => 'মার্কেটপ্লেস ও টাকা তোলার ফি', 'label_en' => 'Marketplace and withdrawal fees',
            'description_bn' => 'ক্লায়েন্ট মোট কত দিয়েছেন, মার্কেটপ্লেস কত কেটেছে আর টাকা তুলতে কত গেছে: ওয়ালেট, মাস বা প্রকল্প ধরে, টাকায়।',
            'description_en' => 'What clients paid, what the marketplace kept and what taking the money out cost: by wallet, month or project, in taka.',
            'route_web' => 'panel.free_wallets.fees', 'sort' => 84,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'service.freelance.wallet.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['service.freelance'], 'offline' => 'none',
        ],
    ],
];
