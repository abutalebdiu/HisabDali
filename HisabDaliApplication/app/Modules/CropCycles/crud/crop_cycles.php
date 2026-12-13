<?php

// M06.01 / M06.02 / M06.04 Crop cycle (SRS R1 Part 3b M06.01, page PG-A20
// list and season plan, PG-A21 form, PG-A22 detail). Business panel. A crop
// cycle is one row of the shared `operations` table (M41.01, Part 3a) with
// operation_type = crop_cycle; App\Models\Operation is shared, so the model
// and its migration live in app/Models and database/migrations.
// Generated with: php artisan hisab:crud crop_cycles. Hand-added after
// generating (keep when regenerating; do not run --force): URL
// /panel/crop-cycles; number CC-YY-SRV0-NNNN; name from the template
// "{crop} {season} {year} – {plot}"; season suggested from the planned
// start and crop year computed (BR-M06.01-02); area checked against the
// plot (BR-M06.01-03); borga landlord and share copied from the plot
// (FR-M06.01-06); status actions (start, harvesting, complete, abandon,
// reopen) through the M41 status flow; delete only without entries; the
// detail page with activity counts, sown area, cost to date, the crop
// calendar and planned vs actual (M06.04); the season plan grid.

return [
    'model' => 'Operation',
    'shared_model' => true,
    'table' => 'operations',
    'route' => 'crop_cycles',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M06.01',
    'permission' => 'agri.crop_cycle.cycle',
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'asset_id' => ['type' => 'relation', 'model' => 'Asset', 'table' => 'assets', 'required' => true],
        'crop_id' => ['type' => 'relation', 'model' => 'Crop', 'table' => 'crops', 'required' => true],
        'crop_variety_id' => ['type' => 'relation', 'model' => 'CropVariety', 'table' => 'crop_varieties'],
        'season_key' => ['type' => 'select', 'options' => ['rabi', 'kharif1', 'kharif2'], 'required' => true, 'help' => true],
        'planned_start_on' => ['type' => 'plan_date', 'required' => true],
        'planned_end_on' => ['type' => 'plan_date'],
        'title' => ['type' => 'text', 'max' => 120, 'searchable' => true, 'help' => true],
        'area_value' => ['type' => 'rate', 'required' => true],
        'planned_qty' => ['type' => 'quantity', 'list' => false],
        'planned_amount' => ['type' => 'money_or_zero', 'list' => false],
        'code' => ['type' => 'code', 'max' => 20, 'form' => false, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['planned', 'active', 'harvesting', 'completed', 'abandoned'], 'form' => false, 'default' => 'planned'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফসলের চক্র',
            'singular' => 'চক্র',
            'fields' => [
                'asset_id' => 'জমি', 'crop_id' => 'ফসল', 'crop_variety_id' => 'জাত', 'season_key' => 'মৌসুম',
                'planned_start_on' => 'কবে শুরু', 'planned_end_on' => 'কবে শেষ', 'title' => 'নাম',
                'area_value' => 'চাষের জমি', 'planned_qty' => 'আশা করা ফলন', 'planned_amount' => 'বাজেট',
                'code' => 'নম্বর', 'status' => 'অবস্থা',
            ],
            'options' => [
                'season_key' => ['rabi' => 'রবি', 'kharif1' => 'খরিফ-১', 'kharif2' => 'খরিফ-২'],
                'status' => ['planned' => 'পরিকল্পনা', 'active' => 'চলছে', 'harvesting' => 'ফসল তোলা চলছে', 'completed' => 'শেষ', 'abandoned' => 'বাদ'],
            ],
            'help' => [
                'season_key' => 'শুরুর তারিখ দেখে মৌসুম ধরা হয়; দরকার হলে বদলান।',
                'title' => 'খালি রাখলে নাম নিজে থেকে হবে, যেমন "আলু রবি ২০২৬ – পুকুর পাড়ের জমি"।',
            ],
        ],
        'en' => [
            'title' => 'Crop cycles',
            'singular' => 'Crop cycle',
            'fields' => [
                'asset_id' => 'Plot', 'crop_id' => 'Crop', 'crop_variety_id' => 'Variety', 'season_key' => 'Season',
                'planned_start_on' => 'Planned start', 'planned_end_on' => 'Planned end', 'title' => 'Name',
                'area_value' => 'Area cultivated', 'planned_qty' => 'Expected yield', 'planned_amount' => 'Budget',
                'code' => 'Number', 'status' => 'Status',
            ],
            'options' => [
                'season_key' => ['rabi' => 'Rabi', 'kharif1' => 'Kharif-1', 'kharif2' => 'Kharif-2'],
                'status' => ['planned' => 'Planned', 'active' => 'Growing', 'harvesting' => 'Harvesting', 'completed' => 'Completed', 'abandoned' => 'Abandoned'],
            ],
            'help' => [
                'season_key' => 'Set from the start date; change it if needed.',
                'title' => 'Leave empty for a name such as "Potato Rabi 2026 – Pond-side plot".',
            ],
        ],
    ],

    // SRS samples: the potato cycle CC-26-K7Q2-0007 and the mustard cycle CC-26-K7Q2-0010.
    'examples' => [
        ['season_key' => 'rabi', 'planned_start_on' => '2026-11-20', 'planned_end_on' => '2027-02-28', 'title' => 'আলু রবি ২০২৬ – পুকুর পাড়ের জমি', 'area_value' => '40', 'planned_qty' => '3600', 'planned_amount' => '60000'],
        ['season_key' => 'rabi', 'planned_start_on' => '2026-12-12', 'planned_end_on' => '2027-03-15', 'title' => 'সরিষা রবি ২০২৬ – উত্তরের জমি', 'area_value' => '33', 'planned_qty' => '240', 'planned_amount' => '9000'],
    ],

    'menu' => false, // the lead's PanelMenu change links "ফসলের চক্র" here
];
