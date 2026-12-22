<?php

// M32.07 AI credit packs (Plan/01 M32). The packs of AI credit a business
// can buy when its free AI drafts of the month are used up: how many
// credits, extra (bonus) credits and the price.
// Generated with: php artisan hisab:crud ai_credit_packs. Hand-added after
// generating (keep when regenerating): price kept in paisa (price_paisa),
// archive and restore in place of delete, one active pack per name, the
// price per credit beside the real average cost of a draft, the audit of
// every change, and the tabs shared by the AI credit pages.

return [
    'model' => 'AiCreditPack',
    'table' => 'ai_credit_packs',
    'route' => 'ai_credit_packs',
    'area' => 'admin',
    'module' => 'M32.07',
    'permission' => 'admin.billing',
    'order_by' => ['sort' => 'asc', 'credits' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'min' => 2, 'max' => 60, 'required' => true, 'searchable' => true],
        'credits' => ['type' => 'integer', 'min' => 1, 'max' => 100000, 'required' => true, 'help' => true],
        'bonus_credits' => ['type' => 'integer', 'min' => 0, 'max' => 100000, 'required' => true, 'default' => 0, 'help' => true],
        // Stored as price_paisa by hand (money is paisa everywhere).
        'price' => ['type' => 'money', 'required' => true, 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 999, 'default' => 0],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'AI ক্রেডিট প্যাক',
            'singular' => 'AI ক্রেডিট প্যাক',
            'fields' => [
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'credits' => 'কয়টি ক্রেডিট',
                'bonus_credits' => 'বাড়তি (বোনাস) ক্রেডিট',
                'price' => 'দাম',
                'sort' => 'ক্রম',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['active' => 'চালু', 'archived' => 'আর্কাইভ'],
            ],
            'help' => [
                'credits' => 'এক প্যাকে কয়টি ক্রেডিট।',
                'bonus_credits' => 'বিনা মূল্যে বাড়তি যা পাবে। না দিলে ০।',
                'price' => 'পুরো প্যাকের দাম, টাকায়। দাম বদলালে শুধু নতুন অর্ডারে লাগবে।',
            ],
        ],
        'en' => [
            'title' => 'AI credit packs',
            'singular' => 'AI credit pack',
            'fields' => [
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'credits' => 'Credits',
                'bonus_credits' => 'Extra (bonus) credits',
                'price' => 'Price',
                'sort' => 'Order',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['active' => 'Active', 'archived' => 'Archived'],
            ],
            'help' => [
                'credits' => 'How many credits in one pack.',
                'bonus_credits' => 'Extra credits given for free. 0 when there are none.',
                'price' => 'Price of the whole pack, in taka. A change applies to new orders only.',
            ],
        ],
    ],

    // Starting prices, to be confirmed by the product owner (the plan has none).
    'examples' => [
        ['name_bn' => '১০০ ক্রেডিট', 'name_en' => '100 credits', 'credits' => 100, 'bonus_credits' => 0, 'price' => '100', 'sort' => 10],
        ['name_bn' => '১,০০০ ক্রেডিট', 'name_en' => '1,000 credits', 'credits' => 1000, 'bonus_credits' => 50, 'price' => '800', 'sort' => 30],
    ],

    'menu' => false,
];
