<?php

// M23.01 Crop cost and yield (RPT-11), the crop cycle summary sheet (RPT-12) and the farm dashboard cards,
// declared by agri.harvest under the layer rule (Core names no vertical, BR-M23.06-08). Read by
// App\Modules\Reports\Support\ReportRegistry (M23.06). Added by hand.
//
// "location_metrics" (FR-M23.04-03, BR-M23.04-02) are the farm figures of the location-wise platform report
// (App\Modules\LocationReports). Stand-in for the manifest key of M31.01: the LocationReports job reads them
// from here; the registry ignores the key.

use App\Modules\CropReports\Support\Cards\RunningCyclesCard;
use App\Modules\CropReports\Support\Cards\SeasonCostCard;
use App\Modules\CropReports\Support\CropReportSettings;
use App\Modules\CropReports\Support\LocationMetrics;

$farm = CropReportSettings::list('business_types');

return [
    'module' => 'agri.harvest',
    'reports' => [
        [
            'key' => 'agri.harvest.crop_results',
            'doc_id' => 'RPT-11',
            'label_bn' => 'ফসলের খরচ ও ফলন',
            'label_en' => 'Crop cost and yield',
            'description_bn' => 'প্রতি চক্র, ফসল, জমি, মৌসুম বা বছর ধরে ফলন, মণপ্রতি খরচ আর লাভ',
            'description_en' => 'Yield, cost per maund and profit by cycle, crop, plot, season or year',
            'kind' => 'report',
            'scope' => 'business',
            'group' => 'farm',
            'permission' => 'agri.crop_cycle.cycle.view',
            'money_permission' => 'core.ledger.ledger.view',
            'export_permission' => 'agri.crop_cycle.cycle.export',
            'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['agri.crop_cycle'],
            'business_types' => $farm,
            'route_web' => 'panel.reports.crop_results',
            'api' => null,
            'offline' => 'local',
            'sort' => 100,
        ],
        [
            // A document for one cycle, opened from the cycle page (not listed in the hub).
            'key' => 'agri.harvest.cycle_summary',
            'doc_id' => 'RPT-12',
            'label_bn' => 'ফসলের চক্রের সারাংশ',
            'label_en' => 'Crop cycle summary sheet',
            'description_bn' => 'একটি চক্রের এক পাতার সারাংশ, প্রিন্ট বা PDF করে পাঠানোর জন্য',
            'description_en' => 'One page about one crop cycle, to print or save as PDF',
            'kind' => 'document',
            'scope' => 'business',
            'group' => 'farm',
            'permission' => 'agri.crop_cycle.cycle.view',
            'money_permission' => 'core.ledger.ledger.view',
            'export_permission' => 'agri.crop_cycle.cycle.export',
            'formats' => ['pdf'],
            'requires_modules' => ['agri.crop_cycle'],
            'business_types' => $farm,
            // No route_web: its page needs a cycle (panel.reports.cycle_summary/{cycle}) and the
            // registry builds hub links with route($name) and no parameters. Opened from the cycle page.
            'route_web' => null,
            'api' => null,
            'offline' => 'local',
            'sort' => 110,
        ],
    ],
    'cards' => [
        [
            'key' => 'agri.harvest.running_cycles',
            'label_bn' => 'চলমান ফসল',
            'label_en' => 'Crops growing now',
            'permission' => 'agri.crop_cycle.cycle.view',
            'money_permission' => 'core.ledger.ledger.view',
            'widget' => 'list',
            'period_aware' => false,
            'max_rows' => (int) CropReportSettings::get('card_rows'),
            'empty' => 'hide',
            'offline' => 'last_copy',
            'route_web' => 'panel.crop_cycles.index',
            'requires_modules' => ['agri.crop_cycle'],
            'business_types' => $farm,
            'sort' => 400,
            'provider' => RunningCyclesCard::class,
        ],
        [
            'key' => 'agri.harvest.season_cost',
            'label_bn' => 'এই মৌসুমের খরচ ও ফলন',
            'label_en' => 'This season: cost and harvest',
            'permission' => 'agri.crop_cycle.cycle.view',
            'money_permission' => 'core.ledger.ledger.view',
            'widget' => 'totals',
            'period_aware' => false,
            'max_rows' => 4,
            'empty' => 'show',
            'offline' => 'last_copy',
            'route_web' => 'panel.reports.crop_results',
            'requires_modules' => ['agri.crop_cycle'],
            'business_types' => $farm,
            'sort' => 410,
            'provider' => SeasonCostCard::class,
        ],
    ],
    'location_metrics' => [
        ['key' => 'agri.farm.plots', 'module' => 'agri.farm', 'label_bn' => 'জমি (টুকরা)', 'label_en' => 'Plots', 'unit' => 'count', 'dimension' => 'none', 'provider' => LocationMetrics\Plots::class],
        ['key' => 'agri.farm.plot_area', 'module' => 'agri.farm', 'label_bn' => 'জমির মাপ', 'label_en' => 'Plot area', 'unit' => 'area_dec', 'dimension' => 'none', 'provider' => LocationMetrics\PlotArea::class],
        ['key' => 'agri.crop_cycle.cycles', 'module' => 'agri.crop_cycle', 'label_bn' => 'ফসলের চক্র', 'label_en' => 'Crop cycles', 'unit' => 'count', 'dimension' => 'crop_season', 'provider' => LocationMetrics\Cycles::class],
        ['key' => 'agri.crop_cycle.cycle_area', 'module' => 'agri.crop_cycle', 'label_bn' => 'চাষের জমি', 'label_en' => 'Area under crop', 'unit' => 'area_dec', 'dimension' => 'crop_season', 'provider' => LocationMetrics\CycleArea::class],
        ['key' => 'agri.harvest.harvest_qty', 'module' => 'agri.harvest', 'label_bn' => 'তোলা ফসল', 'label_en' => 'Harvested quantity', 'unit' => 'qty_base_kg', 'dimension' => 'crop', 'provider' => LocationMetrics\HarvestQty::class],
    ],
];
