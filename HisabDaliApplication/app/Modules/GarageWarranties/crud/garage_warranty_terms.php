<?php

// M84.05 The usual warranties of the garage, by kind of work. Definition for: php artisan hisab:crud garage_warranty_terms.
// Changed by hand after that (batch 47; keep when regenerating): the keys service.garage.reminder.*, no page of one row, a name stands once,
// days or km (one of the two at least), and nothing is proposed: the list starts empty.

return [
    'model' => 'GarageWarrantyTerm',
    'table' => 'garage_warranty_terms',
    'route' => 'garage_warranty_terms',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M84.05',
    'permission' => 'service.garage.reminder',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true],
        'days' => ['type' => 'integer', 'min' => 1, 'max' => 3650, 'help' => true],
        'km' => ['type' => 'integer', 'min' => 1, 'max' => 1000000, 'help' => true],
        'covers' => ['type' => 'select', 'options' => ['labour', 'labour_parts'], 'required' => true, 'default' => 'labour'],
        'words' => ['type' => 'text', 'max' => 200, 'list' => false, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'নিয়মিত ওয়ারেন্টি', 'singular' => 'ওয়ারেন্টি',
            'fields' => ['name' => 'কোন কাজ', 'days' => 'কত দিন', 'km' => 'কত কিমি', 'covers' => 'কী কী থাকবে', 'words' => 'আর কিছু'],
            'options' => ['covers' => ['labour' => 'শুধু মজুরি', 'labour_parts' => 'মজুরি ও পার্টস']],
            'help' => ['name' => 'জব কার্ডে কাজটা যে নামে লেখেন সেটাই লিখুন। বিলের সময় নাম মিললে নিজে থেকে বসে যাবে।', 'days' => 'দিন, কিমি বা দুটোই লিখতে পারেন। আমরা কিছু ঠিক করে দিই না।', 'km' => 'দুটোই লিখলে যেটা আগে আসে সেটাতে শেষ।', 'words' => 'যেমন: পানি ঢুকলে ওয়ারেন্টি নেই।'],
        ],
        'en' => [
            'title' => 'Usual warranties', 'singular' => 'Warranty',
            'fields' => ['name' => 'Which work', 'days' => 'How many days', 'km' => 'How many km', 'covers' => 'What it covers', 'words' => 'Anything else'],
            'options' => ['covers' => ['labour' => 'Labour only', 'labour_parts' => 'Labour and parts']],
            'help' => ['name' => 'Write the name you use for this work on the job card. At the bill it is filled in when the names match.', 'days' => 'You may write days, km or both. Nothing is set by us.', 'km' => 'With both, it ends with the one that comes first.', 'words' => 'For example: not when water got in.'],
        ],
    ],

    'examples' => [
        ['name' => 'নমুনা কাজ', 'days' => 10, 'covers' => 'labour'],
        ['name' => 'আরেকটা নমুনা কাজ', 'km' => 100, 'covers' => 'labour_parts'],
    ],
];
