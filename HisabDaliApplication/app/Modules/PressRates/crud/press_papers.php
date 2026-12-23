<?php

// M46.02 Papers of a printing press. Definition for: php artisan hisab:crud press_papers. Changed by hand after that:
// written by Support\Rates (names in use, the change log), size in thousandths of an inch behind the page, price kept in
// paisa and empty until the press writes it, out of use instead of delete, one form view, the sample list.

return [
    'model' => 'PressPaper',
    'table' => 'press_papers',
    'route' => 'press_papers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M46.02',
    'permission' => 'service.press.rate',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'gsm' => ['type' => 'integer', 'min' => 20, 'max' => 1000, 'help' => true],
        'width' => ['type' => 'quantity', 'required' => true, 'help' => true],
        'height' => ['type' => 'quantity', 'required' => true],
        'price_per' => ['type' => 'select', 'options' => ['ream', 'sheet'], 'required' => true, 'default' => 'ream'],
        'price' => ['type' => 'money_or_zero', 'help' => true],
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'list' => false, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false, 'default' => 0],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাগজের তালিকা', 'singular' => 'কাগজ',
            'fields' => ['name' => 'কাগজের নাম', 'gsm' => 'কত জিএসএম', 'width' => 'শিট চওড়া (ইঞ্চি)', 'height' => 'শিট লম্বা (ইঞ্চি)', 'price_per' => 'দাম কিসের', 'price' => 'দাম (টাকা)', 'item_id' => 'স্টকের কোন পণ্য', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'options' => ['price_per' => ['ream' => 'এক রিম (৫০০ শিট)', 'sheet' => 'এক শিট']],
            'help' => ['name' => 'যেমন: অফসেট, আর্ট পেপার, আর্ট কার্ড', 'gsm' => 'কাগজের গায়ে বা প্যাকেটে লেখা থাকে। না জানলে খালি রাখুন।', 'width' => 'বড় শিটের মাপ, যেমন ২৩ আর ৩৬', 'price' => 'আপনি এখন যে দামে কেনেন। খালি রাখলে হিসাবের পাতায় দাম চাইবে।', 'item_id' => 'এই কাগজ স্টকে রাখলে পণ্যটা বেছে দিন। না রাখলে খালি রাখুন।'],
        ],
        'en' => [
            'title' => 'Papers', 'singular' => 'Paper',
            'fields' => ['name' => 'Name of the paper', 'gsm' => 'GSM', 'width' => 'Sheet width (inch)', 'height' => 'Sheet length (inch)', 'price_per' => 'Price for', 'price' => 'Price (taka)', 'item_id' => 'Item of the stock', 'sort' => 'Place in the list', 'active' => 'In use'],
            'options' => ['price_per' => ['ream' => 'One ream (500 sheets)', 'sheet' => 'One sheet']],
            'help' => ['name' => 'For example: offset, art paper, art card', 'gsm' => 'It is written on the paper or its packet. Leave it empty if you do not know.', 'width' => 'Size of the whole sheet, for example 23 and 36', 'price' => 'What you pay for it now. Left empty, the estimate asks for it.', 'item_id' => 'If you keep this paper in stock, choose the item. Otherwise leave it empty.'],
        ],
    ],

    'examples' => [
        ['name' => 'অফসেট', 'gsm' => 80, 'width' => '23', 'height' => '36', 'price_per' => 'ream', 'sort' => 1],
        ['name' => 'আর্ট কার্ড', 'gsm' => 300, 'width' => '22', 'height' => '28', 'price_per' => 'sheet', 'sort' => 2],
    ],
];
