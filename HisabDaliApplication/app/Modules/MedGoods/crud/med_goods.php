<?php

// M83.01 Medicines of a pharmacy: what a shop has to know of a medicine beside the item (M09) and its row in feed_goods.
// Generated with: php artisan hisab:crud med_goods. Changed by hand after that (batch 46; keep when regenerating): the table is
// med_details, the item is item_id (unique), Support\Medicines is the only writer, the list is by kind, form and company with what
// the shop has, and pages are addressed by the item (/panel/med_goods/{item}).

return [
    'model' => 'MedDetail',
    'table' => 'med_details',
    'route' => 'med_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M83.01',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['brand' => 'asc'],

    'fields' => [
        'brand' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'generic' => ['type' => 'text', 'max' => 200, 'searchable' => true],
        'strength' => ['type' => 'text', 'max' => 60],
        'form' => ['type' => 'select', 'options' => ['tablet', 'capsule', 'syrup', 'suspension', 'drops', 'injection', 'saline', 'cream', 'inhaler', 'suppository', 'powder', 'other']],
        'shelf' => ['type' => 'text', 'max' => 40, 'list' => false],
        'strip_pieces' => ['type' => 'integer', 'min' => 2, 'max' => 1000, 'list' => false],
        'box_count' => ['type' => 'integer', 'min' => 2, 'max' => 1000, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ওষুধ', 'singular' => 'ওষুধ', 'fields' => ['brand' => 'Brand নাম', 'generic' => 'জেনেরিক', 'strength' => 'শক্তি', 'form' => 'ধরন', 'shelf' => 'কোন তাকে', 'strip_pieces' => 'এক পাতায় কয়টা', 'box_count' => 'এক বক্সে কয় পাতা'],
            'options' => ['form' => ['tablet' => 'ট্যাবলেট', 'capsule' => 'ক্যাপসুল', 'syrup' => 'সিরাপ', 'suspension' => 'সাসপেনশন', 'drops' => 'ড্রপ', 'injection' => 'ইনজেকশন', 'saline' => 'স্যালাইন', 'cream' => 'ক্রিম', 'inhaler' => 'ইনহেলার', 'suppository' => 'সাপোজিটরি', 'powder' => 'পাউডার', 'other' => 'অন্য']]],
        'en' => ['title' => 'Medicines', 'singular' => 'Medicine', 'fields' => ['brand' => 'Brand name', 'generic' => 'Generic', 'strength' => 'Strength', 'form' => 'Form', 'shelf' => 'Which shelf', 'strip_pieces' => 'Pieces in a strip', 'box_count' => 'Strips in a box'],
            'options' => ['form' => ['tablet' => 'Tablet', 'capsule' => 'Capsule', 'syrup' => 'Syrup', 'suspension' => 'Suspension', 'drops' => 'Drops', 'injection' => 'Injection', 'saline' => 'Saline', 'cream' => 'Cream', 'inhaler' => 'Inhaler', 'suppository' => 'Suppository', 'powder' => 'Powder', 'other' => 'Other']]],
    ],

    'examples' => [
        ['brand' => 'নমুনা-এ', 'generic' => 'Generic A', 'strength' => '500 mg', 'form' => 'tablet'],
        ['brand' => 'নমুনা-বি', 'generic' => 'Generic B', 'strength' => '100 ml', 'form' => 'syrup'],
    ],
];
