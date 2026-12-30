<?php

/*
 * M85.05 The lists of a hatchery in the list of reports (module key agri.fishery). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 47).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'farm', 'requires_modules' => ['agri.fishery'], 'business_types' => ['fish'], 'permission' => 'agri.fishery.hatchery.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'offline' => 'none'];

return [
    'module' => 'agri.fishery',
    'reports' => [
        ['key' => 'agri.fishery.hatchery_rounds', 'label_bn' => 'হ্যাচারির ব্যাচ', 'label_en' => 'Rounds of the hatchery',
            'description_bn' => 'কোন দিন কোন মাছের ব্যাচ, কত ব্রুড মাছ, কত রেণু ও পোনা।', 'description_en' => 'Each round with its brood fish, and the spawn and fry that came of it.',
            'route_web' => 'panel.hatchery.rounds.index', 'sort' => 96] + $more,
        ['key' => 'agri.fishery.hatchery_months', 'label_bn' => 'হ্যাচারির মাসের হিসাব', 'label_en' => 'Hatchery by month',
            'description_bn' => 'মাস ধরে রেণু ও পোনা কত হলো, বিক্রি হলো, মারা গেল, পুকুরে গেল।', 'description_en' => 'Spawn and fry made, sold, died and moved to own ponds, month by month.',
            'route_web' => 'panel.hatchery.report', 'sort' => 97] + $more,
        ['key' => 'agri.fishery.hatchery_sales', 'label_bn' => 'রেণু ও পোনা বিক্রি', 'label_en' => 'Spawn and fry sold',
            'description_bn' => 'কার কাছে কত, কত দামে, কত বাকি।', 'description_en' => 'To whom, how much, at what price, and what is owed.',
            'route_web' => 'panel.hatchery.sales.index', 'sort' => 98, 'permission' => 'agri.fishery.hatchery.sell'] + $more,
    ],
    'cards' => [],
];
