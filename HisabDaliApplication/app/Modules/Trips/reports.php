<?php

/*
 * M39.04 The profit of trips in the list of reports, and the dashboard card
 * "trips on the road" (module key transport.trip). Read by
 * App\Modules\Reports\Support\ReportRegistry with every other module's
 * reports.php. Added by hand (batch 24).
 */

use App\Modules\Trips\Support\Cards\TripsCard;

return [
    'module' => 'transport.trip',
    'reports' => [
        [
            'key' => 'transport.trip.profit',
            'label_bn' => 'ট্রিপের আয়, খরচ ও লাভ', 'label_en' => 'Income, cost and profit of trips',
            'description_bn' => 'গাড়ি, চালক, পথ বা ট্রিপ ধরে ভাড়া, পথের খরচ, লাভ আর বাকি।',
            'description_en' => 'Freight, cost of the road, profit and dues by vehicle, driver, route or trip.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'transport.trip.trip.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.trips.report', 'requires_modules' => ['transport.trip'], 'offline' => 'none', 'sort' => 62,
        ],
    ],
    'cards' => [
        [
            'key' => 'transport.trip.road', 'label_bn' => 'ট্রিপ', 'label_en' => 'Trips',
            'permission' => 'transport.trip.trip.view', 'money_permission' => null,
            'widget' => 'totals', 'period_aware' => false, 'max_rows' => 3, 'empty' => 'hide', 'offline' => 'last_copy',
            'route_web' => 'panel.trips.index', 'requires_modules' => ['transport.trip'], 'sort' => 17, 'provider' => TripsCard::class,
        ],
    ],
];
