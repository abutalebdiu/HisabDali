<?php

// M85.05 Groups of brood fish. Generated with: php artisan hisab:crud hatch_broods. Changed by hand after that (batch 47; keep when
// regenerating): the pages are /panel/hatchery/broods, how many males and females there are is the sum of hatch_brood_moves,
// Support\Broods is the only writer, the pond or tank is picked from the ponds of the farm, and a group is put away, not deleted.

return [
    'model' => 'HatchBrood',
    'table' => 'hatch_broods',
    'route' => 'hatch_broods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M85.05',
    'permission' => 'agri.fishery.hatchery',
    'menu' => false,
    'order_by' => ['species' => 'asc'],

    'fields' => [
        'species' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'place' => ['type' => 'text', 'max' => 80],
        'origin' => ['type' => 'select', 'options' => ['river', 'own', 'hatchery', 'other'], 'required' => true, 'default' => 'own'],
        'origin_note' => ['type' => 'text', 'max' => 120, 'list' => false],
        'since' => ['type' => 'date', 'required' => true],
        'note' => ['type' => 'text', 'max' => 300, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ব্রুড মাছ', 'singular' => 'ব্রুড মাছ', 'fields' => ['species' => 'কোন মাছ', 'place' => 'কোথায় আছে', 'origin' => 'কোথা থেকে', 'origin_note' => 'কোন নদী বা হ্যাচারি', 'since' => 'কবে থেকে', 'note' => 'নোট'],
            'options' => ['origin' => ['river' => 'নদী থেকে', 'own' => 'নিজের', 'hatchery' => 'অন্য হ্যাচারি থেকে', 'other' => 'অন্য']]],
        'en' => ['title' => 'Brood fish', 'singular' => 'Brood fish', 'fields' => ['species' => 'Which fish', 'place' => 'Where they are', 'origin' => 'From where', 'origin_note' => 'Which river or hatchery', 'since' => 'Since', 'note' => 'Note'],
            'options' => ['origin' => ['river' => 'From a river', 'own' => 'Own', 'hatchery' => 'From another hatchery', 'other' => 'Other']]],
    ],

    'examples' => [
        ['species' => 'রুই', 'origin' => 'river', 'since' => '2026-12-01'],
        ['species' => 'কাতলা', 'origin' => 'own', 'since' => '2026-12-01'],
    ],
];
