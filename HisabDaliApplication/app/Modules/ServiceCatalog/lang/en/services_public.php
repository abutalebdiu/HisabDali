<?php

/* M81 The public pages of services. Words that were there before stand in lang/en/market.php (services). Added by hand (batch 22). */
return [
    'search' => 'Search services',
    'some' => 'What you can get',
    'prices_here' => 'Prices of providers in :place district',
    'other_kinds' => 'Other kinds of service',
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
        'parts' => [
            ['title' => 'Who does the work', 'lines' => [
                'Providers are independent businesses or technicians. HisabDali only brings you together and never sends anybody by itself.',
                'HisabDali looks at the page of every provider before it goes live. The "verified" mark means that their NID and picture were compared. It is no guarantee of the quality of the work.',
            ]],
            ['title' => 'Booking', 'lines' => [
                'You need an account to book, so that we know the mobile number is yours.',
                'You pick the provider. They say yes or no within :minutes minutes. The minutes count between :from in the morning and :to at night, and the answer always comes before the work would begin.',
                'If they say no or do not answer, you can pick somebody else or another time. It costs you nothing.',
                'A booking is not firm until the provider says yes.',
            ]],
            ['title' => 'Price', 'lines' => [
                'Providers set their own prices. What you saw when you booked stays for that booking, even if they change their prices later.',
                'Where the price comes after a look, only the visit charge is fixed beforehand. Agree on the rest with the provider before the work begins, in writing if you can.',
                'Parts cost extra. The page of the service says what is included and what is not.',
                'HisabDali takes no money from you for a booking.',
            ]],
            ['title' => 'Paying', 'lines' => [
                'Pay the provider directly after the work, in cash, bKash or Nagad. The money does not go through HisabDali.',
                'Do not pay everything before the work is done, and ask for a receipt.',
            ]],
            ['title' => 'Cancelling', 'lines' => [
                'You can cancel at any time before the work is due to begin, at no cost.',
                'A provider who cannot come may withdraw too. You then pick somebody else or cancel.',
                'To change the day or the time, cancel the booking and make a new one for now.',
            ]],
            ['title' => 'Warranty', 'lines' => [
                'Usually :days days after the work. For some services it is shorter, longer or none. The page of the service and your booking say so.',
                'The warranty is on the work, and the provider gives it. The warranty on parts comes from whoever sold them.',
                'If the same problem comes back, call the provider first. If that does not help, write to us with the number of the booking.',
            ]],
            ['title' => 'Your details', 'lines' => [
                'Before saying yes a provider sees only your first name, the area, the time, the problem and the pictures.',
                'They see the full address and mobile number after saying yes.',
                'Pictures of the problem are deleted :months months after the day of the work.',
            ]],
        ],
        'trouble' => 'If anything goes wrong, write to us with the number of the booking:',
    ],
];
