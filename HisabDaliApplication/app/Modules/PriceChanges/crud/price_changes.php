<?php

// M64.04 A company sends a new price list: which company, from which day, in which state.
// Generated with: php artisan hisab:crud price_changes. Changed by hand after that (batch 39; keep when regenerating): the goods with
// their prices stand in price_change_lines, Support\PriceChanges is the only writer, saved for today it goes on the goods at once, one
// for a day to come does so by itself that morning, and an applied one is undone, not deleted.

return [
    'model' => 'PriceChange',
    'table' => 'price_changes',
    'route' => 'price_changes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M64.04',
    'permission' => 'commerce.hardware.price',
    'menu' => false,
    'order_by' => ['holds_from' => 'desc'],

    'fields' => [
        'brand' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'holds_from' => ['type' => 'date', 'required' => true],
        'words' => ['type' => 'text', 'max' => 200, 'searchable' => true],
        'state' => ['type' => 'select', 'options' => ['planned', 'applied', 'undone'], 'required' => true, 'default' => 'planned', 'filter' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'কোম্পানির দাম বদল', 'singular' => 'দাম বদল', 'fields' => ['brand' => 'ব্র্যান্ড', 'holds_from' => 'কোন দিন থেকে', 'words' => 'চিঠির নম্বর বা কথা', 'state' => 'অবস্থা'], 'options' => ['state' => ['planned' => 'সামনে', 'applied' => 'চালু হয়েছে', 'undone' => 'ফেরত নেওয়া']]],
        'en' => ['title' => 'Company price changes', 'singular' => 'Price change', 'fields' => ['brand' => 'Brand', 'holds_from' => 'From which day', 'words' => 'Number or words of the letter', 'state' => 'State'], 'options' => ['state' => ['planned' => 'Coming', 'applied' => 'In force', 'undone' => 'Taken back']]],
    ],

    'examples' => [['brand' => 'নমুনা রড', 'holds_from' => '2026-12-20', 'state' => 'applied'], ['brand' => 'নমুনা সিমেন্ট', 'holds_from' => '2026-12-28', 'state' => 'planned']],
];
