<?php

// M46.02 Work after the printing (lamination, cutting, folding, binding, numbering). Definition for: php artisan
// hisab:crud press_finishes. Changed by hand after that: written by Support\Rates, price in paisa and empty until the
// press writes it, out of use instead of delete, one form view, the sample list.

return [
    'model' => 'PressFinish',
    'table' => 'press_finishes',
    'route' => 'press_finishes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M46.02',
    'permission' => 'service.press.rate',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'basis' => ['type' => 'select', 'options' => ['sqin', 'piece', 'thousand', 'job'], 'required' => true, 'default' => 'piece'],
        'price' => ['type' => 'money_or_zero', 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'list' => false, 'default' => 0],
        'active' => ['type' => 'boolean', 'default' => true, 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ছাপার পরের কাজ', 'singular' => 'ছাপার পরের কাজ',
            'fields' => ['name' => 'কাজের নাম', 'basis' => 'দর কিসের হিসাবে', 'price' => 'দর (টাকা)', 'sort' => 'তালিকায় ক্রম', 'active' => 'চালু'],
            'options' => ['basis' => ['sqin' => 'এক হাজার বর্গ ইঞ্চি', 'piece' => 'একটা', 'thousand' => 'এক হাজারটা', 'job' => 'পুরো কাজ একবারে']],
            'help' => ['name' => 'যেমন: লেমিনেশন, বাঁধাই, ভাঁজ, নম্বর বসানো', 'price' => 'নিজে করলে আপনার খরচ, বাইরে করালে তাদের দর। খালি রাখলে হিসাবের পাতায় চাইবে।'],
        ],
        'en' => [
            'title' => 'Work after the printing', 'singular' => 'Work after the printing',
            'fields' => ['name' => 'Name of the work', 'basis' => 'Rate for', 'price' => 'Rate (taka)', 'sort' => 'Place in the list', 'active' => 'In use'],
            'options' => ['basis' => ['sqin' => '1,000 square inches', 'piece' => 'One piece', 'thousand' => '1,000 pieces', 'job' => 'The whole job']],
            'help' => ['name' => 'For example: lamination, binding, folding, numbering', 'price' => 'Your own cost, or what the other shop asks. Left empty, the estimate asks for it.'],
        ],
    ],

    'examples' => [
        ['name' => 'লেমিনেশন', 'basis' => 'sqin', 'sort' => 1],
        ['name' => 'বাঁধাই', 'basis' => 'piece', 'sort' => 2],
    ],
];
