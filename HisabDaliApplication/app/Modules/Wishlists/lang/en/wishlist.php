<?php

// M16.04 Saved products: words in English. The words of the list itself are in lang/en/account.php (wishlist). Added by hand (batch 17).

return [
    'this_browser' => 'For now they are only in this browser. To have them everywhere',
    'cheaper' => 'Cheaper: it was :then when you saved it',
    'dearer' => 'Dearer: it was :then when you saved it',
    'was' => 'It was :then when you saved it',
    'now' => ['sold_out' => 'Sold out now', 'not_sold' => 'Not sold any more'],
    'will_tell' => 'We will tell you when it is back.',
    'full' => 'You can save :max products at most. Remove one first.',
    'saved_by' => ':count people saved this product',
    'news' => [
        'label' => 'Send me a notification when one is cheaper or in stock again (at most once a day for a product)',
        'on' => 'You will hear about your saved products.',
        'off' => 'You will not hear about your saved products any more.',
    ],
    'notice' => [
        'cheaper' => ['title' => 'A saved product is cheaper', 'body' => ':product is now :now, it was :before.'],
        'back' => ['title' => 'A saved product is back', 'body' => ':product is in stock again for :now.'],
    ],
    'admin' => [
        'title' => 'Saved products',
        'intro' => 'Products buyers keep to buy later. Neither the seller nor we see who saved them, only how many.',
        'fields' => ['max' => 'Products one person can save', 'drop_percent' => 'Percent the price must fall to tell people', 'tell_news' => 'Tell people when one is cheaper or in stock again'],
        'start' => 'Starting value: :value',
        'only_super' => 'Only the super admin can change these.',
        'saved' => 'The limits of saved products are saved.',
        'most' => 'Saved by the most people',
        'none' => 'Nobody has saved a product yet.',
        'product' => 'Product', 'seller' => 'Seller', 'people' => 'People',
    ],
    'audit' => ['settings' => 'Limits of saved products changed, :count'],
];
