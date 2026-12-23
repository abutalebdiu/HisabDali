<?php

/*
 * M28.01 The weather on the dashboard (module key agri.weather). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 25).
 */

use App\Modules\Weather\Support\Cards\WeatherCard;

return [
    'module' => 'agri.weather',
    'cards' => [
        [
            'key' => 'agri.weather.today_card', 'label_bn' => 'আবহাওয়া', 'label_en' => 'Weather',
            'permission' => 'agri.weather.forecast.view', 'money_permission' => null,
            'widget' => 'list', 'period_aware' => false, 'max_rows' => 2, 'empty' => 'hide', 'offline' => 'last_copy',
            'route_web' => 'panel.weather.index', 'sort' => 14, 'provider' => WeatherCard::class,
        ],
    ],
];
