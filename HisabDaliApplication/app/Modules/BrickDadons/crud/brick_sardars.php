<?php

// M72.03 Sardars of a brick kiln. Definition for: php artisan hisab:crud brick_sardars.
// Changed by hand after that (batch 42; keep when regenerating): the party (a supplier) is picked or made with a name and mobile, what he
// does are chips (works, json), from where he comes is encrypted, written by Support\Sardars, his page shows his agreements and money ahead.

return [
    'model' => 'BrickSardar',
    'table' => 'brick_sardars',
    'route' => 'brick_sardars',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M72.03',
    'permission' => 'commerce.brick.dadon',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'works' => ['type' => 'checkboxes', 'options' => ['raw', 'load', 'fire', 'unload', 'other'], 'required' => true, 'list' => true],
        'people' => ['type' => 'integer', 'min' => 1, 'max' => 2000, 'list' => true, 'help' => true],
        'from_where' => ['type' => 'text', 'max' => 120],
        'note' => ['type' => 'text', 'max' => 200, 'searchable' => true],
        'is_active' => ['type' => 'boolean', 'default' => true, 'list' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সর্দার',
            'singular' => 'সর্দার',
            'fields' => ['works' => 'কী কাজ করান', 'people' => 'কতজন লোক আনেন', 'from_where' => 'কোথা থেকে আসেন', 'note' => 'নোট', 'is_active' => 'এখনও কাজ করেন'],
            'options' => ['works' => ['raw' => 'কাঁচা ইট', 'load' => 'বোঝাই', 'fire' => 'পোড়ানো', 'unload' => 'নামানো', 'other' => 'অন্য']],
            'help' => ['people' => 'শুধু সংখ্যা। তাঁর লোকদের নাম এখানে লেখা হয় না।'],
        ],
        'en' => [
            'title' => 'Sardars',
            'singular' => 'Sardar',
            'fields' => ['works' => 'What work he does', 'people' => 'How many people he brings', 'from_where' => 'Where he comes from', 'note' => 'Note', 'is_active' => 'Still works here'],
            'options' => ['works' => ['raw' => 'Raw bricks', 'load' => 'Loading', 'fire' => 'Burning', 'unload' => 'Taking out', 'other' => 'Other']],
            'help' => ['people' => 'Only the number. The names of his people are not written here.'],
        ],
    ],

    'examples' => [
        ['works' => ['raw'], 'people' => 20, 'is_active' => true],
        ['works' => ['load', 'unload'], 'people' => 12, 'is_active' => true],
    ],
];
