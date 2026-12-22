<?php

// M17.04 Goods of a delivered online order a buyer wants to send back. Generated with:
// php artisan hisab:crud order_returns. A return is asked for by the buyer on the order's page and moved by
// OrderReturns, so the add, edit and delete pages were taken out after generating; the lines, the steps (agree,
// refuse, received with the money back) and the buyer's form are written by hand (keep when regenerating).

return [
    'model' => 'OrderReturn',
    'table' => 'order_returns',
    'route' => 'order_returns',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M17.04',
    'permission' => 'commerce.seller.order',
    'order_by' => ['asked_at' => 'desc'],

    'fields' => [
        'number' => ['type' => 'text', 'max' => 20, 'required' => true, 'unique' => true, 'searchable' => true],
        'state' => ['type' => 'select', 'options' => ['asked', 'agreed', 'done', 'refused', 'withdrawn'], 'required' => true, 'default' => 'asked', 'form' => false],
        'reason' => ['type' => 'select', 'options' => ['wrong', 'damaged', 'changed'], 'required' => true],
        'note' => ['type' => 'text', 'max' => 500, 'list' => false],
        'answer_note' => ['type' => 'text', 'max' => 300, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফেরত',
            'singular' => 'ফেরত',
            'fields' => ['number' => 'ফেরত নম্বর', 'state' => 'অবস্থা', 'reason' => 'কেন', 'note' => 'ক্রেতার কথা', 'answer_note' => 'বিক্রেতার কথা'],
            'options' => [
                'state' => ['asked' => 'উত্তর দিতে হবে', 'agreed' => 'ফেরত আসছে', 'done' => 'ফেরত নেওয়া হয়েছে', 'refused' => 'নেওয়া হয়নি', 'withdrawn' => 'ক্রেতা তুলে নিয়েছেন'],
                'reason' => ['wrong' => 'ভুল পণ্য এসেছে', 'damaged' => 'নষ্ট বা ভাঙা', 'changed' => 'আর লাগবে না'],
            ],
        ],
        'en' => [
            'title' => 'Returns',
            'singular' => 'Return',
            'fields' => ['number' => 'Return number', 'state' => 'State', 'reason' => 'Why', 'note' => 'Note from the buyer', 'answer_note' => 'Note from the seller'],
            'options' => [
                'state' => ['asked' => 'Needs an answer', 'agreed' => 'Coming back', 'done' => 'Taken back', 'refused' => 'Refused', 'withdrawn' => 'Withdrawn by the buyer'],
                'reason' => ['wrong' => 'Wrong goods came', 'damaged' => 'Spoiled or broken', 'changed' => 'No longer wanted'],
            ],
        ],
    ],

    'examples' => [
        ['number' => 'RT-26-000001', 'reason' => 'damaged', 'note' => 'প্যাকেট ছেঁড়া ছিল'],
        ['number' => 'RT-26-000002', 'reason' => 'wrong', 'note' => 'অন্য চাল এসেছে'],
    ],

    'menu' => false, // PanelMenu links it only when M15 is on
];
