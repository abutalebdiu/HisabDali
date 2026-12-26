<?php

use App\Modules\PoultryDaily\Support\Cards\FarmTodayCard;

/*
 * M57.02 The book of a flock by day and the deaths of a poultry farm in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry
 * with every other module's reports.php. Only for a business of type poultry. Added by hand (batch 35).
 */

$both = ['kind' => 'report', 'scope' => 'business', 'requires_modules' => ['agri.livestock'], 'business_types' => ['poultry'], 'permission' => 'agri.livestock.unit.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'offline' => 'none'];

return [
    'module' => 'agri.livestock',
    'reports' => [
        ['key' => 'agri.livestock.poultry_days', 'label_bn' => 'ব্যাচের দিনের খাতা', 'label_en' => 'Book of a batch by day', 'description_bn' => 'দিন ধরে বয়স, খাবার, পানি, মৃত্যু ও ওজন।', 'description_en' => 'Age, feed, water, deaths and weight by day.', 'route_web' => 'panel.poultry_daily.index', 'sort' => 76, 'group' => 'farm'] + $both,
        ['key' => 'agri.livestock.poultry_deaths', 'label_bn' => 'মুরগির মৃত্যুর হিসাব', 'label_en' => 'Deaths of birds', 'description_bn' => 'কোন ব্যাচে কবে কয়টা মারা গেছে, কী কারণে।', 'description_en' => 'How many died in which batch, when and of what.', 'route_web' => 'panel.poultry_deaths.index', 'sort' => 77, 'group' => 'farm'] + $both,
    ],
    'cards' => [
        [
            'key' => 'agri.livestock.poultry_today', 'label_bn' => 'আজকের খামার', 'label_en' => 'The farm today', 'kind' => 'card', 'scope' => 'business', 'requires_modules' => ['agri.livestock'], 'business_types' => ['poultry'], 'permission' => 'agri.livestock.unit.view', 'money_permission' => null,
            'widget' => 'totals', 'period_aware' => false, 'max_rows' => 3, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.poultry_daily.index', 'provider' => FarmTodayCard::class, 'sort' => 5,
        ],
    ],
];
