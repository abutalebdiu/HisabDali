<?php

/*
 * M49.03 Loans of an association to its members in the list of reports (module
 * key community.association). Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Added by hand (batch 30).
 */

return [
    'module' => 'community.association',
    'reports' => [
        [
            'key' => 'community.association.loans',
            'label_bn' => 'সদস্যদের ঋণ: বাকি, দেরি ও আদায়', 'label_en' => 'Loans of members: left, late and collected',
            'description_bn' => 'কার কত ঋণ বাকি, কত আসার কথা ছিল, কত দিন দেরি, আর এই সময়ে কত এসেছে।',
            'description_en' => 'Who owes how much, what was expected, how late it is, and what came in this time.',
            'route_web' => 'panel.coop_loans.report', 'sort' => 96,
            'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.association.loan.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.association'], 'offline' => 'none',
        ],
    ],
];
