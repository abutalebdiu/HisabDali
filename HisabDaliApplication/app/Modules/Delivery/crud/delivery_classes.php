<?php

// M19.01 Kinds of goods for delivery: perishable, heavy, food, pesticide …
// Each kind says by which way it may reach the buyer (the seller's own man,
// a courier, somebody else, fetched from the shop), how far, up to what
// weight a courier takes it, and which kinds may not be sent in one order
// with it. A shop category belongs to one kind (the table under the list);
// a category without one is "normal" and goes every way.
// Generated with: php artisan hisab:crud delivery_classes. Hand-added after
// generating (keep when regenerating): the kinds to keep apart are the kinds
// of the list itself, both sides follow; "normal" cannot be deleted; the
// categories of each kind; audit; the two keys of this page
// (admin.delivery.view and .update).

$how = ['yes', 'near', 'no'];

return [
    'model' => 'DeliveryClass',
    'table' => 'delivery_classes',
    'route' => 'delivery_classes',
    'area' => 'admin',
    'module' => 'M19.01',
    'permission' => 'admin.delivery',
    'menu' => false,
    'order_by' => ['sort' => 'asc', 'name_bn' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 30, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true, 'list' => false],
        'own' => ['type' => 'select', 'options' => $how, 'required' => true, 'default' => 'yes'],
        'courier' => ['type' => 'select', 'options' => $how, 'required' => true, 'default' => 'yes'],
        'other' => ['type' => 'select', 'options' => $how, 'required' => true, 'default' => 'yes', 'help' => true],
        'agent' => ['type' => 'select', 'options' => $how, 'required' => true, 'default' => 'yes', 'help' => true],
        'pickup' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'courier_max_kg' => ['type' => 'integer', 'min' => 1, 'max' => 10000, 'help' => true],
        'apart' => ['type' => 'checkboxes', 'options' => ['perishable', 'food', 'feed'], 'help' => true],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 10, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'পণ্যের ধরন অনুযায়ী delivery',
            'singular' => 'পণ্যের ধরন',
            'fields' => [
                'key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'own' => 'বিক্রেতার নিজের লোক', 'courier' => 'কুরিয়ার',
                'other' => 'অন্য কেউ', 'agent' => 'Delivery agent', 'pickup' => 'দোকান থেকে নেওয়া যাবে', 'courier_max_kg' => 'কুরিয়ারে সর্বোচ্চ কেজি', 'apart' => 'একসাথে পাঠানো যাবে না', 'sort' => 'ক্রম',
            ],
            'options' => [
                'own' => ['yes' => 'সব জায়গায়', 'near' => 'শুধু নিজ জেলায়', 'no' => 'না'],
                'courier' => ['yes' => 'সব জায়গায়', 'near' => 'শুধু নিজ জেলায়', 'no' => 'না'],
                'other' => ['yes' => 'সব জায়গায়', 'near' => 'শুধু নিজ জেলায়', 'no' => 'না'],
                'agent' => ['yes' => 'সব জায়গায়', 'near' => 'শুধু নিজ জেলায়', 'no' => 'না'],
                'apart' => ['perishable' => 'পচনশীল', 'food' => 'খাবার', 'feed' => 'পশুখাদ্য'],
            ],
            'help' => [
                'key' => 'ছোট ইংরেজি অক্ষর, যেমন fragile। পরে বদলানো যায় না।',
                'other' => 'ভ্যান, পরিচিত কেউ বা বাস।',
                'agent' => 'HisabDali-র যাচাই করা agent। এঁরা শুধু নিজের উপজেলায় কাজ করেন।',
                'pickup' => 'বন্ধ করলে ক্রেতা দোকানে গিয়েও নিতে পারবেন না।',
                'courier_max_kg' => 'ওজন জানা থাকলে এর বেশি হলে কুরিয়ার বাছা যাবে না। খালি রাখলে সীমা নেই।',
                'apart' => 'এক বিক্রেতার এক অর্ডারে এই ধরনের সাথে এগুলো বাসায় পাঠানো যাবে না।',
            ],
        ],
        'en' => [
            'title' => 'Delivery by kind of goods',
            'singular' => 'Kind of goods',
            'fields' => [
                'key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'own' => 'The seller\'s own man', 'courier' => 'Courier',
                'other' => 'Somebody else', 'agent' => 'Delivery agent', 'pickup' => 'May be fetched from the shop', 'courier_max_kg' => 'Most kg by courier', 'apart' => 'Not sent together with', 'sort' => 'Order',
            ],
            'options' => [
                'own' => ['yes' => 'Everywhere', 'near' => 'Own district only', 'no' => 'No'],
                'courier' => ['yes' => 'Everywhere', 'near' => 'Own district only', 'no' => 'No'],
                'other' => ['yes' => 'Everywhere', 'near' => 'Own district only', 'no' => 'No'],
                'agent' => ['yes' => 'Everywhere', 'near' => 'Own district only', 'no' => 'No'],
                'apart' => ['perishable' => 'Perishable', 'food' => 'Food', 'feed' => 'Animal feed'],
            ],
            'help' => [
                'key' => 'Small English letters, for example fragile. It cannot be changed later.',
                'other' => 'A van, somebody known or a bus.',
                'agent' => 'An agent HisabDali checked. They work in their own upazilas only.',
                'pickup' => 'Off: the buyer cannot fetch it from the shop either.',
                'courier_max_kg' => 'Above this, when the weight is known, a courier cannot be chosen. Empty = no limit.',
                'apart' => 'In one order of one seller these are not sent home together with this kind.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'fragile', 'name_bn' => 'ভঙ্গুর', 'name_en' => 'Fragile', 'own' => 'yes', 'courier' => 'near', 'other' => 'no', 'pickup' => true, 'courier_max_kg' => 5, 'apart' => [], 'sort' => 90],
        ['key' => 'liquid', 'name_bn' => 'তরল', 'name_en' => 'Liquid', 'own' => 'yes', 'courier' => 'no', 'other' => 'yes', 'pickup' => true, 'courier_max_kg' => 10, 'apart' => ['food'], 'sort' => 95],
    ],
];
