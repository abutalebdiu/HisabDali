<?php

// M85.01 The ponds and ghers of a fish farm.
// Generated with: php artisan hisab:crud fish_ponds. Changed by hand after that (batch 47; keep when regenerating): name, size, depth and
// state are the asset's (M30.02, M33.01), so a pond is added, changed, closed and opened again through Support\Ponds, the list shows cards
// with what is in the water, several ponds can be added by lines, and nothing is deleted.

return [
    'model' => 'FishPond',
    'table' => 'fish_ponds',
    'route' => 'fish_ponds',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M85.01',
    'permission' => 'agri.livestock.unit',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'use' => ['type' => 'select', 'options' => ['grow', 'nursery', 'brood', 'tank'], 'required' => true],
        'kind' => ['type' => 'select', 'options' => ['pond', 'gher', 'canal', 'tank'], 'required' => true],
        'size' => ['type' => 'quantity'],
        'size_unit' => ['type' => 'text', 'max' => 20, 'list' => false],
        'water' => ['type' => 'text', 'max' => 100, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'পুকুর ও ঘের', 'singular' => 'পুকুর', 'fields' => ['use' => 'কী কাজে', 'kind' => 'কী ধরনের', 'size' => 'আয়তন', 'size_unit' => 'আয়তনের মাপ', 'water' => 'পানি কোথা থেকে আসে'], 'options' => ['use' => ['grow' => 'মাছ বড় করা', 'nursery' => 'পোনা বড় করা (নার্সারি)', 'brood' => 'ব্রুড মাছ', 'tank' => 'হ্যাচারির ট্যাংক'], 'kind' => ['pond' => 'পুকুর', 'gher' => 'ঘের', 'canal' => 'খাল বা খাঁচা', 'tank' => 'ট্যাংক']]],
        'en' => ['title' => 'Ponds and ghers', 'singular' => 'Pond', 'fields' => ['use' => 'Used for', 'kind' => 'Kind', 'size' => 'Size', 'size_unit' => 'Unit of the size', 'water' => 'Where its water comes from'], 'options' => ['use' => ['grow' => 'Growing fish', 'nursery' => 'Nursery', 'brood' => 'Brood fish', 'tank' => 'Tank of the hatchery'], 'kind' => ['pond' => 'Pond', 'gher' => 'Gher', 'canal' => 'Canal or cage', 'tank' => 'Tank']]],
    ],

    'examples' => [
        ['use' => 'grow', 'kind' => 'pond', 'size' => 33],
        ['use' => 'nursery', 'kind' => 'pond', 'size' => 10],
    ],
];
