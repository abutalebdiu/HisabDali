<?php

// M79.04 The business's own names for allowances (যাতায়াত, টিফিন ...) and for
// piece work (শার্ট সেলাই ...), chosen on the pay form of an employee.
// Generated with: php artisan hisab:crud pay_items. Hand-added after
// generating (keep when regenerating): one name once in its kind, the usual
// rate only for piece work, no delete while a pay structure has it, the
// permission hr.salary.manage, only while M79 is on. Batch 19.

return [
    'model' => 'PayItem',
    'table' => 'pay_items',
    'route' => 'pay_items',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M79.04',
    'permission' => 'hr.salary',
    'menu' => false,
    'order_by' => ['kind' => 'asc', 'name' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['allowance', 'piece'], 'required' => true, 'default' => 'allowance', 'editable' => false, 'help' => true],
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'unit' => ['type' => 'text', 'max' => 20, 'help' => true],
        'active' => ['type' => 'boolean', 'default' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ভাতা ও পিসের নাম',
            'singular' => 'ভাতা বা পিসের কাজ',
            'fields' => ['kind' => 'কোনটা', 'name' => 'নাম', 'unit' => 'একক', 'active' => 'চালু'],
            'options' => ['kind' => ['allowance' => 'ভাতা', 'piece' => 'পিসের কাজ']],
            'help' => ['kind' => 'বাড়িভাড়া আর চিকিৎসা ভাতা আগে থেকেই আছে, এখানে লিখতে হয় না।', 'unit' => 'পিসের কাজ হলে, যেমন: টি, গজ, হাজার।', 'active' => 'বন্ধ করলে নতুন বেতন কাঠামোয় দেখাবে না; যাঁর আছে তাঁর থাকবে।'],
        ],
        'en' => [
            'title' => 'Names of allowances and piece work',
            'singular' => 'Allowance or piece work',
            'fields' => ['kind' => 'Which', 'name' => 'Name', 'unit' => 'Unit', 'active' => 'On'],
            'options' => ['kind' => ['allowance' => 'Allowance', 'piece' => 'Piece work']],
            'help' => ['kind' => 'House rent and medical allowance are there already.', 'unit' => 'For piece work, for example: pcs, yard, thousand.', 'active' => 'When off it does not show on new pay structures; those who have it keep it.'],
        ],
    ],

    'examples' => [
        ['kind' => 'allowance', 'name' => 'যাতায়াত ভাতা', 'unit' => 'মাস', 'active' => true],
        ['kind' => 'piece', 'name' => 'শার্ট সেলাই', 'unit' => 'টি', 'active' => true],
    ],
];
