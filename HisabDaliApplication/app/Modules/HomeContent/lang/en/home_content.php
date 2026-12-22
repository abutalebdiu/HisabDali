<?php

// M24.06 The front pages of the website and the shop: words in English. Added by hand (batch 15).

return [
    'title' => 'Home page content',
    'intro' => 'What the front pages of the website and the shop show. Look at it first, then publish.',
    'is_draft' => 'This is not live yet. Press "Publish" when it is right.',
    'notice' => 'Notice at the top',
    'notice_help' => 'One line at the very top of the page, for example a holiday or something new.',
    'link_help' => 'One of our pages like /shop, or an outside address that starts with https://. It may be empty.',
    'places' => ['both' => 'In both places', 'site' => 'Front page of the website', 'shop' => 'Front page of the shop'],
    'pages' => ['site' => 'Front page of the website', 'shop' => 'Front page of the shop'],
    'words_help' => ['site' => 'Empty = the words of now stay.', 'shop' => 'These words show while no banner is running. Empty = the words of now stay.'],
    'sections_title' => 'Which parts, and in what order',
    'sections_help' => 'Untick a part to leave it out. The smaller number shows first.',
    'at' => 'Order of :section',
    'sections' => [
        'site' => ['services' => 'Services', 'spotlight' => 'Picked ads (paid places)', 'types' => 'For which businesses', 'steps' => 'Start in three steps', 'features' => 'What you get', 'faq' => 'Questions and answers', 'pricing' => 'About prices', 'app' => 'Mobile app'],
        'shop' => [
            'perks' => 'Good to know for buyers', 'categories' => 'Categories', 'picked' => 'Picked products', 'new' => 'New products', 'deals' => 'Cheaper now', 'popular' => 'Popular products',
            'rows' => 'Products by category', 'vehicles' => 'Vehicles and big machines', 'sellers' => 'Sellers', 'faq' => 'Questions and answers', 'sell' => 'Start selling',
        ],
    ],
    'picks' => 'Picked for the shop',
    'picks_help' => 'Pick nothing and it goes by itself as before. A product or shop that is no longer on is left out by itself.',
    'products_help' => 'The address of one product page on each line, :max at most.',
    'sellers_help' => 'The address of one shop page on each line, :max at most.',
    'fields' => [
        'notice_on' => 'Notice on', 'notice_bn' => 'Notice (Bangla)', 'notice_en' => 'Notice (English)', 'notice_link' => 'Where a click goes', 'notice_from' => 'From', 'notice_to' => 'To', 'notice_place' => 'Where it shows',
        'title_bn' => 'Big words (Bangla)', 'title_en' => 'Big words (English)', 'text_bn' => 'Words below (Bangla)', 'text_en' => 'Words below (English)',
        'categories' => 'Only these categories', 'products' => 'Picked products', 'sellers' => 'Picked sellers',
    ],
    'publish' => 'Publish',
    'look' => ['site' => 'Look at the home page', 'shop' => 'Look at the shop'],
    'preview' => ['site' => 'Only you see this. The home page will look like this.', 'shop' => 'Only you see this. The front page of the shop will look like this.', 'back' => 'Go back and publish'],
    'saved' => 'The pages are live as you set them.',
    'reset' => 'Back to the start',
    'reset_ask' => 'The notice, words, order and picks will be deleted and both pages will be as they were. Go on?',
    'back' => 'Both pages are as they were.',
    'faq_title' => 'Common questions',
    'picked_title' => 'Our picks',
    'errors' => [
        'link' => 'Give one of our pages (starting with /) or an https:// address.',
        'notice' => 'Write the notice in both languages to switch it on.',
        'products' => '":line" is not on sale now, or the address is wrong.',
        'sellers' => 'There is no open shop at ":line".',
        'too_many' => ':max at most.',
    ],
    'audit' => ['saved' => 'Words and parts of the front pages changed', 'reset' => 'Front pages set back to the start'],
];
