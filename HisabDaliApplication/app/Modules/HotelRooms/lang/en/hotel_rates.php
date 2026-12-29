<?php

// M69.01 Prices of certain days: words in English. Added by hand (batch 41).

return [
    'title' => 'Price of each night',
    'singular' => 'Price of certain days',
    'new' => 'Price of certain days',
    'help' => 'If the price is another one at Eid, on long holidays or on Fridays and Saturdays, write it here. On all other days the price of the kind of room counts.',
    'special' => 'Prices of certain days',
    'which' => 'When several prices fit one night, the most exact one counts: dates and weekdays together, then dates alone, then weekdays alone, and last the price of the kind of room.',
    'none' => 'No other price is written yet.',
    'days' => ':from to :to',
    'night' => 'Night',
    'empty' => 'Not written',
    'prev' => 'Month before',
    'next' => 'Next month',
    'usual' => 'Other days :sum',
    'name_hint' => 'Eid, weekend',
    'weekdays_help' => 'If none is ticked, it counts on every day of the week.',
    'prices_help' => 'A kind of room that you leave empty keeps its price.',
    'weekdays' => ['sat' => 'Sat', 'sun' => 'Sun', 'mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri'],
    'fields' => ['name' => 'What for', 'from_on' => 'First night', 'to_on' => 'Last night', 'weekdays' => 'On which days of the week', 'price' => 'Price of one night', 'prices' => 'Price'],
    'errors' => [
        'rate_name' => 'Write what this price is for, for example Eid.',
        'rate_days' => 'Please check the first and the last night.',
        'rate_when' => 'Write dates or tick days of the week, at least one of them.',
        'rate_price' => 'Write the price of one night.',
        'rate_over' => ':type: on some of these days there is another price, ":name". Choose other days, or change that one.',
        'rates_many' => 'No more than :n prices can be kept. Delete old ones.',
    ],
    'audit' => ['created' => 'Price of certain days written: :name (:type)', 'updated' => 'Price of certain days changed: :name (:type)', 'deleted' => 'Price of certain days deleted: :name (:type)'],
];
