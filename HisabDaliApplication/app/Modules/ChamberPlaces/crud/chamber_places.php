<?php

// M76.04 The chambers of a doctor who sits at more than one. Definition for: php artisan hisab:crud chamber_places.
// Changed by hand after that (batch 45; keep when regenerating): written by Support\Places (each chamber has an operation in the books, the second one
// is added in one form together with the name of the first), nothing is deleted but closed, no address is asked, and the page of accounts by chamber.

return [
    'model' => 'ChamberPlace',
    'table' => 'chamber_places',
    'route' => 'chamber_places',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M76.04',
    'permission' => 'health.chamber.place',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 60, 'required' => true, 'list' => true, 'searchable' => true, 'help' => true],
        'sms_name' => ['type' => 'text', 'max' => 25, 'help' => true],
        'sort' => ['type' => 'integer', 'list' => true],
        'state' => ['type' => 'select', 'options' => ['active', 'closed'], 'required' => true, 'default' => 'active', 'list' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কয়েকটি চেম্বার',
            'singular' => 'চেম্বার',
            'fields' => ['name' => 'চেম্বারের নাম', 'sms_name' => 'SMS-এ এই চেম্বারের যে নাম যাবে', 'sort' => 'তালিকায় কত নম্বরে', 'state' => 'অবস্থা'],
            'options' => ['state' => ['active' => 'চলছে', 'closed' => 'বন্ধ']],
            'help' => ['name' => 'যেমন: বাজারের চেম্বার। ঠিকানা লাগবে না।', 'sms_name' => 'খালি রাখলে সব চেম্বারের জন্য লেখা নামটাই যাবে।'],
        ],
        'en' => [
            'title' => 'Several chambers',
            'singular' => 'Chamber',
            'fields' => ['name' => 'Name of the chamber', 'sms_name' => 'Name of this chamber in an SMS', 'sort' => 'Place in the list', 'state' => 'State'],
            'options' => ['state' => ['active' => 'Running', 'closed' => 'Closed']],
            'help' => ['name' => 'For example: the chamber by the bazar. No address is needed.', 'sms_name' => 'Left empty, the common name for SMS is used.'],
        ],
    ],

    'examples' => [
        ['name' => 'বাজারের চেম্বার', 'sort' => 1, 'state' => 'active'],
        ['name' => 'হাসপাতাল রোডের চেম্বার', 'sort' => 2, 'state' => 'active'],
    ],
];
