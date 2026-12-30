<?php

use App\Modules\GarageReports\Support\GarageCard;

/* M84.03 Income and profit of a garage in the list of reports, and the card of the first page. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 47). */
return [
    'module' => 'service.garage',
    'reports' => [[
        'module' => 'service.garage', 'key' => 'service.garage.month', 'label_bn' => 'গ্যারেজের আয় ও লাভ', 'label_en' => 'Income and profit of the garage', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
        'description_bn' => 'মজুরি, পার্টস ও তার কেনা দাম, কমিশন, অন্য খরচ আর কত থাকল। গাড়ি, কাজ, মেকানিক ও জব কার্ড ধরে।', 'description_en' => 'Labour, parts and their cost, commission, other costs and what is left; by vehicle, work, mechanic and job.',
        'permission' => 'service.garage.report.view', 'money_permission' => 'service.garage.report.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.garage_report.index',
        'requires_modules' => ['service.garage'], 'business_types' => ['garage'], 'offline' => 'none', 'sort' => 64,
    ]],
    'cards' => [[
        'module' => 'service.garage', 'key' => 'service.garage.day_card', 'label_bn' => 'আজকের গ্যারেজ', 'label_en' => 'The garage today', 'permission' => 'service.garage.job.view', 'money_permission' => 'service.garage.bill.record', 'requires_modules' => ['service.garage'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.garage_jobs.index', 'sort' => 1, 'provider' => GarageCard::class,
    ]],
];
