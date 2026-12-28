<?php

// M65.01, M65.05 Floats and recharge balances of an agent. Generated with: php artisan hisab:crud mfs_floats. Changed by hand after that
// (batch 39; keep when regenerating): each is a payment account of kind mobile_wallet with a row beside it, so Support\Floats is the only
// writer and makes or chooses the account; the balance is read from the ledger by Support\FloatBook; there is no delete (it is closed);
// the list is the page of all money at the counter, with the drawer.

return [
    'model' => 'MfsFloat',
    'table' => 'mfs_floats',
    'route' => 'mfs_floats',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M65.01',
    'permission' => 'commerce.mfs_agent.float',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['agent', 'recharge'], 'required' => true, 'default' => 'agent', 'editable' => false],
        'provider' => ['type' => 'select', 'options' => ['bkash', 'nagad', 'rocket', 'upay', 'gp', 'robi', 'airtel', 'banglalink', 'teletalk', 'other'], 'required' => true],
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'low_paisa' => ['type' => 'money'],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'ফ্লোট ও ক্যাশ', 'singular' => 'ফ্লোট', 'fields' => ['kind' => 'কীসের', 'provider' => 'কোম্পানি', 'name' => 'নাম', 'low_paisa' => 'এর নিচে নামলে জানাও', 'sort' => 'কত নম্বরে দেখাবে'], 'options' => ['kind' => ['agent' => 'মোবাইল ব্যাংকিং', 'recharge' => 'রিচার্জ'], 'provider' => ['bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'রকেট', 'upay' => 'উপায়', 'gp' => 'গ্রামীণফোন', 'robi' => 'রবি', 'airtel' => 'এয়ারটেল', 'banglalink' => 'বাংলালিংক', 'teletalk' => 'টেলিটক', 'other' => 'অন্য']]],
        'en' => ['title' => 'Floats and cash', 'singular' => 'Float', 'fields' => ['kind' => 'What for', 'provider' => 'Company', 'name' => 'Name', 'low_paisa' => 'Tell me when it falls below', 'sort' => 'Place in the list'], 'options' => ['kind' => ['agent' => 'Mobile banking', 'recharge' => 'Recharge'], 'provider' => ['bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'upay' => 'Upay', 'gp' => 'Grameenphone', 'robi' => 'Robi', 'airtel' => 'Airtel', 'banglalink' => 'Banglalink', 'teletalk' => 'Teletalk', 'other' => 'Other']]],
    ],

    'examples' => [['kind' => 'agent', 'provider' => 'bkash', 'name' => 'bKash এজেন্ট'], ['kind' => 'recharge', 'provider' => 'gp', 'name' => 'গ্রামীণফোন রিচার্জ']],
];
