<?php

// Personal ads (M80, R2) and service booking (M81, R3) website pages, the
// one search and the shop / ads / services tabs. MS1a sample screens.
return [
    'breadcrumb' => 'You are here',

    'tabs' => [
        'label' => 'Market sections',
        'shop' => 'Shop',
        'ads' => 'Ads',
        'services' => 'Services',
    ],

    'search' => [
        'title' => 'Search',
        'label' => 'Search products, ads or services',
        'placeholder' => 'Search products, ads or services…',
        'button' => 'Search',
        'for' => 'Results for ":query"',
        'empty_query' => 'Type what you are looking for above. Shop, ads and services are searched together.',
        'none' => 'No ":query" in this section. Try another tab or other words.',
    ],

    'sample_note' => [
        'shop' => 'Those marked "Sample" are examples. All other products are real.',
        'ads' => 'Those marked "Sample" are examples. All other ads are real.',
    ],

    'ads' => [
        'title' => 'Ads',
        'hero_title' => 'Sell your things, new or used',
        'hero_text' => 'Phones, cars, flats to rent, land, cattle, tuition. All you need is an account, no business.',
        'hero_points' => [
            'Anyone of 18 or older with an account can post',
            'We look at the ads of new posters before they go live',
            'Buyers reach you by phone or chat',
        ],
        'post' => 'Post an ad',
        'browse' => 'Browse categories',
        'goods' => 'Goods and property',
        'service_ads' => 'Work and service ads',
        'service_ads_note' => 'Technicians and tutors advertise here. To compare prices and book straight away, see',
        'count' => ':count ads',
        'top' => 'TOP',
        'top_title' => 'TOP ads',
        'latest' => 'Newest ads',
        'urgent' => 'Urgent',
        'found' => ':count ads found',
        'post_here' => 'Post an ad here',
        'other_categories' => 'Other categories',
        'empty' => 'No ads match this search.',
        'post_first' => 'Be the first to post one',
        'per_month' => ':amount/month',
        'price_from' => 'From :amount',
        'today' => 'Today',
        'days_ago' => ':days days ago',
        'kind_person' => 'Personal ad',
        'kind_business' => 'Business ad',
        'verified' => 'Verified',
        'verified_long' => 'Mobile number verified',
        'photos' => ':count photos',
        'description' => 'Description',
        'member_since' => 'Member since :year',
        'show_number' => 'Show number',
        'chat' => 'Chat',
        'offer' => 'Make an offer',
        'number_note' => 'Log in to see the number and chat. Never send money in advance.',
        'save' => 'Save',
        'report' => 'Report',
        'related' => 'Similar ads',
    ],

    'conditions' => [
        'new' => 'New',
        'like_new' => 'Like new',
        'good' => 'Good',
        'fair' => 'Fair',
        'reconditioned' => 'Reconditioned',
    ],

    'filters' => [
        'title' => 'Filter',
        'district' => 'District',
        'condition' => 'Condition',
        'any' => 'Any',
        'min' => 'Min price',
        'max' => 'Max price',
        'digits' => 'Bangla or English digits both work.',
        'sort' => 'Sort',
        'sorts' => [
            'new' => 'Newest first',
            'price_low' => 'Lowest price first',
            'price_high' => 'Highest price first',
        ],
        'apply' => 'Show',
    ],

    'safety' => [
        'title' => 'Buy and sell safely',
        'tips' => [
            'Pay only after you have seen the item.',
            'Never send bKash or Nagad money in advance.',
            'Meet where there are people around.',
            'Check land and house papers yourself.',
            'If in doubt, press "Report".',
        ],
    ],

    // Posting an ad and "my ads" have their own words since batch 19: app/Modules/Classifieds/lang/*/classifieds.php.
    // Also on the booking form (M81).
    'post' => ['choose' => 'Choose', 'fix_errors' => 'Some fields are not right. Fix the ones marked in red.'],

    'mine' => [
        'title' => 'My ads',
    ],

    'services' => [
        'title' => 'Services',
        'hero_title' => 'Good people for jobs at home, and you choose',
        'hero_text' => 'AC, fridge, electrical, plumbing, cleaning, moving. See each provider\'s own price and free times, then book.',
        'search_placeholder' => 'Like AC service',
        'categories' => 'Kinds of service',
        'count' => ':count services',
        'popular' => 'Popular services',
        'pick_note' => 'Pick a service to compare providers\' prices side by side.',
        'none_here' => 'No services in this kind yet.',
        'minutes' => 'About :count minutes',
        'warranty' => 'Warranty',
        'warranty_days' => ':days-day warranty',
        'no_warranty' => 'None',
        'time' => 'Time',
        'includes' => 'Included in the price',
        'excludes' => 'Not included',
        'your_district' => 'Your district',
        'how_title' => 'How it works',
        'how' => [
            ['Pick a service', 'Choose what you need, how many and when.'],
            ['You choose the provider', 'Compare the prices and free times of providers in your area, and pick yourself.'],
            ['The provider answers', 'They have :minutes minutes to answer, not counting the night. If they say no or do not answer, pick someone else at no cost.'],
            ['Pay after the work', 'Pay the provider in cash, bKash or Nagad when it is done. Usually :days days of warranty.'],
        ],
        'join_title' => 'Do you run a repair or home service business?',
        'join_text' => 'Open a "Repair and home service" business on HisabDali and offer services at your own prices.',
        'join' => 'Join as a provider',
    ],

    'book' => [
        'fields' => [
            'problem' => 'problem',
        ],
        'payments' => [
            'cash' => 'Cash',
            'bkash' => 'bKash',
            'nagad' => 'Nagad',
        ],
    ],

    'booking' => [
        'title' => 'Booking status',
        'details' => 'Booking details',
    ],
];
