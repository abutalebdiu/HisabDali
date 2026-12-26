<?php

/*
 * M63.03 Repairs by day, technician, kind of fault and state in the list of
 * reports (module key commerce.phone_shop). Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 38).
 */

return [
    'module' => 'commerce.phone_shop',
    'reports' => [
        [
            'key' => 'commerce.phone_shop.repairs',
            'label_bn' => 'মেরামতের কাজ ও আয়', 'label_en' => 'Repairs: work and income',
            'description_bn' => 'দিন, মিস্ত্রি, সমস্যা ও অবস্থা ধরে কত জিনিস এলো, কত তৈরি হলো, কত ফেরত গেল, মেরামতের আয় আর parts-এর দাম।',
            'description_en' => 'By day, technician, fault and state: taken in, ready, handed back, income of repairs and what the parts cost.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'commerce.phone_shop.repair.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.repairs.report', 'requires_modules' => ['commerce.phone_shop'], 'offline' => 'none', 'sort' => 72,
        ],
    ],
    'cards' => [],
];
