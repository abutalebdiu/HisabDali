<?php

// M81.15 Complaints about services: only the words that differ from complaint.php, under the same keys (Complaint::says), and a few of their own.
// Added by hand (batch 23).

return [
    // The same keys as in complaint.php.
    'order' => 'Booking',
    'seller' => 'Provider',
    'person' => 'Buyer',
    'photos_help' => 'JPG, PNG or WebP. Only the buyer, the provider and HisabDali see the pictures.',
    'kinds' => [
        'no_show' => 'The provider did not come', 'came_late' => 'Came late', 'bad_work' => 'The work is not good', 'overcharged' => 'Asked for more money than agreed', 'damage' => 'Something was damaged',
        'manner' => 'Rude behaviour', 'warranty' => 'Work under warranty was not done', 'other_service' => 'Something else',
        'not_home' => 'The buyer was not at home', 'not_paid' => 'The buyer did not pay', 'buyer_manner' => 'Rude behaviour of the buyer', 'other_buyer' => 'Something else',
    ],
    'waits_on' => ['buyer' => 'Waiting for the buyer', 'seller' => 'Waiting for the provider', 'support' => 'HisabDali is looking at it'],
    'results' => [
        'settled' => 'Both sides settled it', 'provider_fault' => 'The provider is at fault', 'buyer_fault' => 'The buyer is at fault', 'not_shown' => 'There is no proof for the complaint', 'other' => 'Another decision',
    ],
    'sides' => ['buyer' => 'Buyer', 'seller' => 'Provider', 'support' => 'HisabDali', 'system' => 'By itself'],
    'actions' => ['from_warranty' => 'came from a request under the warranty', 'passed_on' => 'no answer came in time, so HisabDali looks at it', 'fell_silent' => 'closed, because no answer came'],
    'buyer' => [
        'help' => 'The provider answers first. After :seller hours without an answer HisabDali looks at it. It should be settled within :hours hours.',
        'back_order' => 'Back to the booking',
        'about_you' => 'The provider wrote this to HisabDali about your booking. Write your side below.',
        'who' => 'About whom',
        'until' => 'You can complain until :time.',
        'title' => 'Tell us if something is wrong',
        'words_only' => 'The provider and HisabDali read what you write. Your number is not shown here.',
        'danger_title' => 'In danger',
        'danger' => 'If there is a fire, a fight, a theft or somebody is hurt, call 999 first. It is open 24 hours and the call is free. Then tell us below.',
        'danger_call' => 'Call 999',
    ],
    'panel' => [
        'intro' => 'Answer what buyers complain about their bookings. After :hours hours without an answer HisabDali looks at it.',
        'search' => 'Number of a complaint, an order or a booking',
        'yours' => 'written by you',
        'write' => 'Write more',
        'on_booking' => 'There is a complaint about this booking',
        'money_waits' => 'Money paid online for this booking is not released until the complaint is settled.',
        'about_buyer' => 'Tell HisabDali about the buyer',
        'about_buyer_help' => 'HisabDali looks at it within :hours hours. The buyer reads it too and can answer. Write only what happened.',
        'send' => 'Send to HisabDali',
    ],
    'admin' => [
        'asks' => ['buyer' => 'To the buyer, who should answer', 'seller' => 'To the provider, who should answer', 'note' => 'Only our own note'],
        'answer_help' => 'Both the buyer and the provider read it, except a note.',
        'decide_help' => 'Both sides read it and the complaint is closed. No money moves. The provider gives the day of a free visit, and where compensation is on it is decided apart, below.',
        'earlier' => 'Other complaints about this booking',
    ],
    'notice' => [
        'seller' => [
            'opened' => ['title' => 'Complaint :number about a booking', 'body' => 'A buyer says: :kind. Please answer.'],
            'fell_silent' => ['title' => 'Complaint :number is closed', 'body' => 'Your answer did not come. You can open it again if it is not settled.'],
        ],
        'buyer' => [
            'told' => ['title' => 'About your booking: :number', 'body' => 'The provider wrote to HisabDali: :kind. Tell us your side.'],
            'solved' => ['title' => 'Complaint :number is settled', 'body' => 'The provider says it is settled.'],
        ],
        'support' => [
            'asked_help' => ['title' => 'Complaint :number', 'body' => 'The buyer asks HisabDali to look at it.'],
            'passed_on' => ['title' => 'Complaint :number', 'body' => 'No answer came in time. HisabDali has to look at it.'],
        ],
    ],
    'audit' => [
        'opened' => 'Complaint :number about a service booking', 'solved' => 'Complaint :number was called settled by the one who made it',
    ],

    // Its own words.
    'by' => 'Written by',
    'from_provider' => 'written by the provider',
    'filter' => 'What it is about',
    'filter_all' => 'Orders, services, all',
    'abouts' => ['order' => 'Online order', 'service' => 'Service', 'other' => 'Something else'],
    'settings_note' => 'How many hours a complaint about a service may take is set with the services.',
    'settings_link' => 'Settings of services',
];
