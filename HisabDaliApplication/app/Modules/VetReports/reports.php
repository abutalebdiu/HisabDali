<?php

use App\Modules\VetReports\Support\VetCard;

/* M78 Income and costs of a vet clinic in the list of reports, and the card of the first page. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 45). */
return [
    'module' => 'health.vet',
    'reports' => [[
        'module' => 'health.vet', 'key' => 'health.vet.report', 'label_bn' => 'ক্লিনিকের আয় ও খরচ', 'label_en' => 'Income and costs of the clinic', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
        'description_bn' => 'কয়টি ভিজিট হলো, কত ফি, কত টাকার ওষুধ বিক্রি, কত পাওয়া গেছে, কত বাকি আর খরচ বাদে কত থাকল।', 'description_en' => 'Visits, fees, medicine sold, money taken and owed, and what is left after the costs.',
        'permission' => 'health.vet.report.view', 'money_permission' => 'health.vet.report.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.vet_report.index',
        'requires_modules' => ['health.vet'], 'business_types' => ['vet'], 'offline' => 'none', 'sort' => 63,
    ]],
    'cards' => [[
        'module' => 'health.vet', 'key' => 'health.vet.day_card', 'label_bn' => 'আজকের ক্লিনিক', 'label_en' => 'The clinic today', 'permission' => 'health.vet.visit.view', 'money_permission' => 'health.vet.report.view', 'requires_modules' => ['health.vet'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 4, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.vet_visits.index', 'sort' => 1, 'provider' => VetCard::class,
    ]],
];
