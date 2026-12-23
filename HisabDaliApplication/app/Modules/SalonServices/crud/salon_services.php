<?php

// M42.01 Services of a salon. Definition for: php artisan hisab:crud salon_services. The pages were
// written by hand in its style, because a row spans two tables; do not write over them (--force). By hand: name, English name and price belong to
// the item of type service behind each row and are written by Support\Services; packages with
// their parts; the list by kind; out of use instead of delete; the sample list; many prices at
// once; the price list on paper; one form view for adding and changing.

return [
    'model' => 'SalonService',
    'table' => 'salon_services',
    'route' => 'salon_services',
    'area' => 'panel',
    'module' => 'M42.01',
    'permission' => 'service.salon.service',
    'menu' => false,
    'order_by' => ['kind' => 'asc', 'sort' => 'asc'],

    'fields' => [
        'item_id' => ['type' => 'relation', 'model' => 'Item', 'table' => 'items', 'required' => true, 'form' => false],
        'kind' => ['type' => 'select', 'options' => ['hair', 'beard', 'face', 'skin', 'nails', 'makeup', 'bridal', 'massage', 'henna', 'other'], 'required' => true],
        'for_whom' => ['type' => 'select', 'options' => ['women', 'men', 'children', 'all'], 'required' => true, 'default' => 'all'],
        'minutes' => ['type' => 'integer', 'min' => 5, 'max' => 720, 'required' => true],
        'price_from' => ['type' => 'boolean', 'default' => false, 'help' => true],
        'is_package' => ['type' => 'boolean', 'default' => false, 'form' => false],
        'note' => ['type' => 'text', 'max' => 200, 'searchable' => true, 'help' => true, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 0, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সেবা ও দাম',
            'singular' => 'সেবা',
            'fields' => ['item_id' => 'পণ্যের তালিকার সেবা', 'kind' => 'ধরন', 'for_whom' => 'কার জন্য', 'minutes' => 'কত মিনিট লাগে', 'price_from' => 'এটা শুরুর দাম', 'is_package' => 'প্যাকেজ', 'note' => 'ছোট নোট', 'sort' => 'ক্রম'],
            'options' => [
                'kind' => ['hair' => 'চুল', 'beard' => 'দাড়ি ও শেভ', 'face' => 'মুখ', 'skin' => 'ত্বক', 'nails' => 'হাত, পা ও নখ', 'makeup' => 'মেকআপ', 'bridal' => 'বউ সাজ', 'massage' => 'মালিশ', 'henna' => 'মেহেদি', 'other' => 'অন্যান্য'],
                'for_whom' => ['women' => 'নারী', 'men' => 'পুরুষ', 'children' => 'বাচ্চা', 'all' => 'সবাই'],
            ],
            'help' => ['price_from' => 'দাম মানুষভেদে বাড়লে টিক দিন।', 'note' => 'ছাপানো দামের তালিকায় নামের নিচে দেখায়।'],
        ],
        'en' => [
            'title' => 'Services and prices',
            'singular' => 'Service',
            'fields' => ['item_id' => 'Service in the list of products', 'kind' => 'Kind', 'for_whom' => 'For whom', 'minutes' => 'Minutes it takes', 'price_from' => 'This is the lowest price', 'is_package' => 'Package', 'note' => 'Short note', 'sort' => 'Order'],
            'options' => [
                'kind' => ['hair' => 'Hair', 'beard' => 'Beard and shave', 'face' => 'Face', 'skin' => 'Skin', 'nails' => 'Hands, feet and nails', 'makeup' => 'Make-up', 'bridal' => 'Bridal', 'massage' => 'Massage', 'henna' => 'Henna', 'other' => 'Other'],
                'for_whom' => ['women' => 'Women', 'men' => 'Men', 'children' => 'Children', 'all' => 'Everybody'],
            ],
            'help' => ['price_from' => 'Tick this when the price differs from person to person.', 'note' => 'Shown under the name on the printed price list.'],
        ],
    ],

    'examples' => [
        ['kind' => 'hair', 'for_whom' => 'all', 'minutes' => 20, 'sort' => 1],
        ['kind' => 'face', 'for_whom' => 'women', 'minutes' => 60, 'sort' => 2],
    ],
];
