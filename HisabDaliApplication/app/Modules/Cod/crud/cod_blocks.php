<?php

// M18.10 Mobile numbers the platform treats on its own when goods are paid
// at the door: "block" = can only fetch goods from the shop, "allow" = never
// stopped by the count of parcels not taken (CodRisk), for a buyer whose
// story was checked. A number without a row follows the count alone.
// Generated with: php artisan hisab:crud cod_blocks. Hand-added after
// generating (keep when regenerating): the number as +880…, once only; what
// the number did so far beside it; audit; the two keys of this page
// (admin.cod_block.view and .update).

return [
    'model' => 'CodBlock',
    'table' => 'cod_blocks',
    'route' => 'cod_blocks',
    'area' => 'admin',
    'module' => 'M18.10',
    'permission' => 'admin.cod_block',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'mobile' => ['type' => 'mobile', 'required' => true, 'unique' => true, 'searchable' => true, 'editable' => false],
        'kind' => ['type' => 'select', 'options' => ['block', 'allow'], 'required' => true, 'default' => 'block'],
        'until' => ['type' => 'plan_date', 'help' => true],
        'reason' => ['type' => 'text', 'max' => 250, 'required' => true, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'হাতে টাকা দেওয়া বন্ধ বা খোলা',
            'singular' => 'নম্বর',
            'fields' => ['mobile' => 'মোবাইল নম্বর', 'kind' => 'কী করবেন', 'until' => 'কবে পর্যন্ত', 'reason' => 'কেন'],
            'options' => ['kind' => ['block' => 'বাসায় পাঠানো বন্ধ', 'allow' => 'সবসময় চলবে']],
            'help' => ['until' => 'এই দিনটাতেও চলবে। খালি রাখলে আপনি না বদলানো পর্যন্ত।'],
        ],
        'en' => [
            'title' => 'Paying at the door: stopped and allowed numbers',
            'singular' => 'Number',
            'fields' => ['mobile' => 'Mobile number', 'kind' => 'What to do', 'until' => 'Until', 'reason' => 'Why'],
            'options' => ['kind' => ['block' => 'No delivery', 'allow' => 'Always allowed']],
            'help' => ['until' => 'Counts on this day too. Empty = until you change it.'],
        ],
    ],

    'examples' => [
        ['mobile' => '+8801712345678', 'kind' => 'block', 'reason' => 'তিনবার ভুয়া অর্ডার দিয়েছেন'],
        ['mobile' => '+8801812345678', 'kind' => 'allow', 'reason' => 'কথা বলে দেখা হয়েছে, কুরিয়ারের ভুল ছিল'],
    ],
];
