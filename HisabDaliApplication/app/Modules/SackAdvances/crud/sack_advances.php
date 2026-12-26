<?php

// M61.04 An advance a licensed lender gave a farmer against sacks that lie in the storage.
// Generated with: php artisan hisab:crud sack_advances. Changed by hand after that (batch 37; keep when regenerating): written only by
// Support\SackAdvances and only while AdvanceGate is open, with its sacks in sack_advance_lots and its steps (paid back, let go, the word of
// the lender) in sack_advance_steps; number, status and the sums are set by them alone, and there is no edit and no delete: a wrong entry is taken back.

return [
    'model' => 'SackAdvance',
    'table' => 'sack_advances',
    'route' => 'sack_advances',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M61.04',
    'permission' => 'agri.rice_mill.advance',
    'menu' => false,
    'order_by' => ['number' => 'desc'],

    'fields' => [
        'number' => ['type' => 'integer', 'min' => 1, 'max' => 999999],
        'given_on' => ['type' => 'date', 'required' => true],
        'due_on' => ['type' => 'date', 'required' => true],
        'way' => ['type' => 'select', 'options' => ['direct', 'through'], 'required' => true, 'default' => 'direct'],
        'lender_ref' => ['type' => 'text', 'max' => 80, 'list' => false, 'searchable' => true],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'বস্তার বিপরীতে অগ্রিম', 'singular' => 'অগ্রিম', 'fields' => ['number' => 'নম্বর', 'given_on' => 'কোন দিন দিয়েছে', 'due_on' => 'ফেরতের দিন', 'way' => 'টাকা কীভাবে গেল', 'lender_ref' => 'ঋণদাতার নম্বর', 'note' => 'নোট'],
            'options' => ['way' => ['direct' => 'ঋণদাতা সরাসরি কৃষককে দিয়েছে', 'through' => 'আমাদের হাত দিয়ে']]],
        'en' => ['title' => 'Advances against sacks', 'singular' => 'Advance', 'fields' => ['number' => 'Number', 'given_on' => 'Day it was given', 'due_on' => 'Day to pay back', 'way' => 'How the money went', 'lender_ref' => 'Reference of the lender', 'note' => 'Note'],
            'options' => ['way' => ['direct' => 'The lender gave it to the farmer', 'through' => 'Through our hands']]],
    ],

    'examples' => [
        ['number' => 1, 'given_on' => '2026-12-20', 'due_on' => '2027-05-20', 'way' => 'direct'],
        ['number' => 2, 'given_on' => '2026-12-22', 'due_on' => '2027-06-20', 'way' => 'through'],
    ],
];
