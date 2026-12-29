<?php

// M77.04 Reagents, kits, tubes and films of a diagnostic centre: what the centre has to know of an item (M09) beside the item itself. Definition
// for: php artisan hisab:crud diag_reagents. Changed by hand after that (batch 45; keep when regenerating): the item is item_id (unique), made in
// the same form by Items\Support\ItemBook with its first lot, Support\Reagents is the only writer, and pages are addressed by the item.

return [
    'model' => 'DiagReagent',
    'table' => 'diag_reagents',
    'route' => 'diag_reagents',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M77.04',
    'permission' => 'health.diagnostic.reagent',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['reagent', 'kit', 'tube', 'film', 'other'], 'required' => true, 'default' => 'reagent'],
        'keep_cool' => ['type' => 'boolean', 'default' => false],
        'tests_each' => ['type' => 'integer', 'min' => 1, 'max' => 100000, 'help' => true],
        'company_name' => ['type' => 'text', 'max' => 100, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'রিএজেন্ট ও কিট', 'singular' => 'জিনিস', 'fields' => ['kind' => 'কী জিনিস', 'keep_cool' => 'ঠান্ডায় রাখতে হয়', 'tests_each' => 'একটায় মোটামুটি কয়টা টেস্ট হয়', 'company_name' => 'কোম্পানি'],
            'options' => ['kind' => ['reagent' => 'রিএজেন্ট', 'kit' => 'কিট', 'tube' => 'টিউব', 'film' => 'ফিল্ম', 'other' => 'অন্য']], 'help' => ['tests_each' => 'না জানলে খালি রাখুন।']],
        'en' => ['title' => 'Reagents and kits', 'singular' => 'Supply', 'fields' => ['kind' => 'What it is', 'keep_cool' => 'Keep it cool', 'tests_each' => 'About how many tests one gives', 'company_name' => 'Company'],
            'options' => ['kind' => ['reagent' => 'Reagent', 'kit' => 'Kit', 'tube' => 'Tube', 'film' => 'Film', 'other' => 'Other']], 'help' => ['tests_each' => 'Leave it empty if you do not know.']],
    ],

    'examples' => [['kind' => 'reagent', 'keep_cool' => true, 'tests_each' => 50, 'company_name' => 'নমুনা কোম্পানি'], ['kind' => 'tube', 'keep_cool' => false]],
];
