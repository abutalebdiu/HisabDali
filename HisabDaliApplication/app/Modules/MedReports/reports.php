<?php

use App\Modules\MedReports\Support\PharmacyCard;

/* M83 Sales and profit of a pharmacy and its accounts with companies in the list of reports, and the card of the first page. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 46). */
return [
    'module' => 'commerce.pharmacy',
    'reports' => [
        ['key' => 'commerce.pharmacy.report', 'label_bn' => 'ফার্মেসির বিক্রি ও লাভ', 'label_en' => 'Sales and profit of the pharmacy', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'description_bn' => 'কত বিক্রি, কেনা দাম বাদে কত থাকল, কত টাকা এলো, কী কেনা হলো, আর মেয়াদ শেষ মালে কত গেল।', 'description_en' => 'Sales, what is left after the buying price, money taken, purchases, and what was lost to medicine out of date.',
            'permission' => 'commerce.pharmacy.report.view', 'money_permission' => 'commerce.pharmacy.report.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.med_report.index',
            'requires_modules' => ['commerce.pharmacy'], 'business_types' => ['pharmacy'], 'offline' => 'none', 'sort' => 64],
        // The page is that of CompanyDues; the key is a pharmacy's own, because its permission is (CompanyDues\Support\CompanyReport::key).
        ['key' => 'commerce.pharmacy.companies', 'label_bn' => 'কোম্পানির হিসাব', 'label_en' => 'Accounts with companies', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'description_bn' => 'কোন কোম্পানি কত পাবে, কতটার দিন পেরিয়েছে, সামনে কবে দিতে হবে।', 'description_en' => 'What is owed to each company, how much of it is late, and what has to be paid next.',
            'permission' => 'commerce.pharmacy.company.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'route_web' => 'panel.med_report.companies',
            'requires_modules' => ['commerce.pharmacy'], 'business_types' => ['pharmacy'], 'offline' => 'none', 'sort' => 83],
    ],
    'cards' => [[
        'key' => 'commerce.pharmacy.day_card', 'label_bn' => 'আজকের ফার্মেসি', 'label_en' => 'The pharmacy today', 'permission' => 'core.inventory.item.view', 'money_permission' => 'commerce.pharmacy.report.view', 'requires_modules' => ['commerce.pharmacy'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 6, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.med_goods.index', 'business_types' => ['pharmacy'], 'sort' => 1, 'provider' => PharmacyCard::class,
    ]],
];
