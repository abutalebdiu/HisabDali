<?php

/* M81 The public pages of services. Words that were there before stand in lang/en/market.php (services). Added by hand (batch 22). */
return [
    'search' => 'Search services',
    'some' => 'What you can get',
    'prices_here' => 'Prices of providers in :place district',
    'other_kinds' => 'Other kinds of service',
    // M16.02 (batch 50): the buyer looks in one union.
    'union' => [
        'page' => 'Providers work in whole upazilas. So you see those of the whole of :upazila upazila, not only of :union.',
        'list' => 'Providers work in whole upazilas. So the page of a service shows those of the whole of :upazila upazila, not only of :union.',
    ],
    'others' => 'More of this kind',
    'shut_now' => 'New bookings are not taken at the moment. If you need something, write to us with the form below.',
    'card' => [
        'nobody' => 'Nobody has set a price yet', 'nobody_here' => 'Nobody in your district yet',
        'visit_free' => 'Price after a look, free visit', 'visit_from' => 'Visit from :amount, then a price', 'hour_from' => 'From :amount an hour',
    ],
    'options' => 'What you can choose',
    'option' => 'Which one',
    'any_option' => 'Show the prices of all',
    'price_how' => 'How the price is made',
    'price_types' => [
        'fixed' => 'Every provider sets their own price. The price you see when you book stays for that booking.',
        'visit_quote' => 'The provider comes and looks first, then tells you the price. Work starts only if you agree. If not, you pay only the visit charge, which you know beforehand.',
        'hourly' => 'The price is for an hour. You see the price of all the hours you book beforehand.',
    ],
    'sorts' => ['near' => 'Nearest first', 'price' => 'Lowest price first', 'rating' => 'Best rating first'],
    'show' => 'Show providers',
    'pick_place' => 'Pick your district and upazila to see who does this there and what they ask.',
    'everywhere_from' => 'From :amount in the whole country',
    'found' => ':count providers in :place',
    'you_pick' => 'You decide who comes. HisabDali never sends anybody by itself.',
    'not_here' => [
        'title' => 'Not open in :place yet',
        'nobody' => 'No provider takes this work here yet. Write what you need, and we will call to tell you whether somebody can come.',
        'shut' => 'Booking of this service is closed in this area at the moment. Write what you need, and we will call to tell you whether somebody can come.',
    ],
    'ad' => [
        'title' => 'You can book this provider for a day and time',
        'text' => 'See the prices and free times of :name and book.',
        'book' => 'Book',
        'kind' => ':kind: compare prices',
    ],
    'policy' => [
        'title' => 'Rules, warranty and cancelling',
        'intro' => 'What happens when you book a service and who is responsible for what, in plain words.',
        'trouble' => 'If anything goes wrong, write to us with the number of the booking:',
    ],
];
