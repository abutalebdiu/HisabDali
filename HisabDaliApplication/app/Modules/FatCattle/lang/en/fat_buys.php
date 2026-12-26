<?php

// M59.01 Buying animals: English. Added by hand (batch 36).

return [
    'title' => 'Buying animals',
    'new' => 'I bought animals',
    'one' => 'A purchase',
    'none' => 'No purchase is written yet.',
    'none_then' => 'Nothing was bought in these days.',
    'animal' => 'Animal :n',
    'more' => 'Tag, colour, teeth, age',
    'more_animals' => 'More animals (:from to :to)',
    'n_animals' => 'Animals: :n',
    'count' => 'Animals',
    'all' => 'Total',
    'per_kg' => ':price a kilo',
    'no_price' => 'No price is written',
    'undone' => 'Taken back',
    'undone_why' => 'Taken back on :day: :reason',
    'undo' => 'Take back the whole purchase',
    'live_total' => 'Price :price, other costs :costs, together :total',
    'parts' => ['costs' => 'Other costs of the day', 'pay' => 'Money', 'animals' => 'Animals'],
    'pays' => ['now' => 'Paid in full', 'part' => 'Paid in part', 'due' => 'Nothing paid yet'],
    'shared' => ['price' => 'By price', 'alike' => 'In equal parts'],
    'shared_by' => ['price' => 'Toll, broker and carriage are shared by price: a dearer animal bears more.', 'alike' => 'Toll, broker and carriage are shared in equal parts.'],
    'sums' => ['price' => 'Price of the animals', 'toll' => 'Toll', 'broker' => 'Broker', 'transport' => 'Carriage', 'costs' => 'Toll, broker, carriage', 'total' => 'Together', 'due' => 'Due on that day'],
    'fields' => [
        'done_on' => 'Bought on', 'place' => 'From where', 'place_name' => 'Name of the haat or place', 'lot_name' => 'or the name of a new lot', 'price' => 'Price (৳)', 'name' => 'Name, or how you know it', 'kg' => 'Weight (kg), if known', 'age_months' => 'Age (months)',
        'toll' => 'Toll of the haat (৳)', 'broker' => 'Broker (৳)', 'transport' => 'Carriage (৳)', 'shared' => 'How to share them', 'pay' => 'Did you pay the price?', 'paid' => 'How much you paid (৳)', 'payment_account_id' => 'Paid from', 'party_id' => 'Seller', 'party_name' => 'or a new name', 'note' => 'Note', 'form_key' => 'Form', 'rows' => 'Animals', 'unit' => 'Tape in', 'lot_id' => 'Lot',
    ],
    'help' => [
        'form' => 'Write all animals bought on one day at one haat together. Was it on the farm before?',
        'costs' => 'One sum for all animals. The part of each animal goes to its own costs. What you write here is not written again on the page of costs.',
        'lot_name' => 'For example "Eid 2027". It makes a new lot.',
        'account' => 'Toll, broker and carriage are paid from here too.',
        'party' => 'When all is paid, the name may stay empty.',
        'list' => '"Due on that day" is what was open then. What is due now stands on the page of the seller.',
        'undo' => 'The price, toll, broker, carriage and the animals go back together.',
    ],
    'errors' => ['same_name' => 'This name is written twice. Give another one.'],
    'done' => ['bought' => 'The purchase is written. You can add pictures on the page of each animal.', 'undone' => 'The purchase was taken back.'],
    'audit' => ['created' => 'Animals bought: :n, :total', 'undone' => 'Purchase of animals taken back: :n'],
];
