<?php

// M23.04 Location-wise report (RPT-14 business report, RPT-15 platform report PG-D22). Added by hand.
// Same keys in lang/bn/location_reports.php. MSG-M23.04-xx texts noted beside their keys.

return [
    'levels' => [
        'division' => 'Division',
        'district' => 'District',
        'upazila' => 'Upazila',
        'union' => 'Union',
        'village' => 'Village',
    ],
    'units' => [
        'area_dec' => 'decimal',
        'kg' => 'kg',
    ],
    'export' => [
        'csv' => 'CSV',
        'xlsx' => 'Excel',
    ],
    'msg' => [
        // MSG-M23.04-03
        'no_names' => 'No business or person names and no money amounts here. Cells of fewer than :min businesses are hidden.',
        // MSG-M23.04-04
        'stale' => 'Today\'s figures are not ready yet; showing the figures of :time',
        // MSG-M23.04-09
        'other_crops' => 'Other crops',
        // MSG-M23.04-10
        'lowest_level' => 'Lower levels are not shown',
        'no_areas' => 'No areas at this level',
        'format_not_allowed' => 'This file type is not available here',
        'too_many_rows' => 'Too many rows (at most :max); pick a lower level or fewer metrics',
    ],
    'platform' => [
        'title' => 'Platform report by location',
        'computed_at' => 'Figures made: :time',
        'period_kind' => 'Period kind',
        'period' => 'Period',
        'kinds' => [
            'month' => 'Month',
            'season' => 'Season',
            'crop_year' => 'Crop year',
        ],
        'business_type' => 'Business type',
        'all_types' => 'All types',
        'crop' => 'Crop',
        'all_crops' => 'All crops',
        'metrics' => 'What to count',
        'show' => 'Show',
        'area' => 'Area',
        'bangladesh' => 'Bangladesh',
        'level' => 'Showing: :level',
        'total' => 'Total',
    ],
    'area' => [
        'level' => 'Area level',
        'buyers' => 'Buyers',
        'net_sales' => 'Net sales',
        // MSG-M23.04-07
        'dues_column' => 'Owed by buyers',
        // MSG-M23.04-05
        'unknown_area' => 'Area not known',
        // MSG-M23.04-06
        'unknown_hint' => ':n parties have no address; add their area to show them in the right place',
        // MSG-M23.04-08
        'empty' => 'No sales or dues in this period',
        'cash_buyer' => 'Cash buyers',
        'total' => 'Total',
        'note' => 'A buyer\'s area comes from their village name as it is now. Owed by buyers = the balance (1100) on the last day. Total sales match the sales report.',
    ],
];
