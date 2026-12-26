<?php

// M59.01 The animals of a fattening farm: English. Added by hand (batch 36).

return [
    'title' => 'Fattening cattle',
    'intro' => 'Each animal by itself: how long it is here, what it weighs, how much it grows a day.',
    'new' => 'An animal that was here before',
    'edit' => 'Change the animal',
    'none' => 'No animal is written yet. Press "I bought animals" after the haat, or "An animal that was here before".',
    'none_gone' => 'None has left yet.',
    'no_match' => 'No such animal was found.',
    'search' => 'Search by name or tag',
    'all' => 'All',
    'no_lot' => 'In no lot',
    'nav' => ['label' => 'Pages of fattening', 'cattle' => 'Animals', 'buys' => 'Buying', 'costs' => 'Costs', 'weights' => 'Weights', 'plans' => 'Vaccines and medicine', 'sales' => 'Sales', 'advances' => 'Booking money', 'profit' => 'Profit', 'here' => 'The list of now', 'gone' => 'Animals that have left'],
    'sorts' => ['big' => ['bull' => 'Bull', 'ox' => 'Ox', 'female' => 'Female'], 'small' => ['bull' => 'Male', 'ox' => 'Castrated male', 'female' => 'Female'], 'any' => ['bull' => 'Bull or male', 'ox' => 'Ox or castrated male', 'female' => 'Female']],
    'places' => ['haat' => 'Haat', 'home' => 'From a home', 'other' => 'Another place'],
    'parts' => ['more' => 'More'],
    'fields' => [
        'name' => 'Name', 'tag' => 'Ear tag', 'kind' => 'Animal', 'sort' => 'Which', 'lot_id' => 'Lot', 'got_on' => 'Here since', 'breed' => 'Breed', 'colour' => 'Colour', 'teeth' => 'Teeth', 'age_years' => 'Age (years)', 'age_months' => 'and months',
        'kg' => 'Weight on that day (kg)', 'how' => 'How it was weighed', 'girth' => 'Girth', 'length' => 'Length', 'unit' => 'Tape in', 'place' => 'From where', 'place_name' => 'Name of the haat or place', 'price' => 'Price', 'price_before' => 'What it had cost (৳)', 'price_words' => 'The price in words (only to remember)',
        'photo' => 'Picture', 'notes' => 'Note', 'form_key' => 'Form', 'reason' => 'Reason',
    ],
    'help' => [
        'new' => 'One that was on the farm before HisabDali. Bought it just now?',
        'name' => 'Left empty it is named "Cow 1", "Cow 2" and so on.',
        'got_on' => 'If you do not remember the day, give one close to it. Nothing can be written for this animal before that day.',
        'price_before' => 'It counts as a cost of this animal. Your cash of today does not go down: the money was paid before.',
        'price_words' => 'For example "about 80 thousand". It does not go into the accounts.',
        'teeth' => 'For example "two teeth", "four teeth".',
        'age_now' => 'Written now: :age. Leave empty to keep it.',
    ],
    'card' => [
        'days' => ':n days on the farm', 'n_days' => ':n days', 'price' => 'Bought for', 'booked' => 'Booked', 'wait' => 'Not to be sold for meat until :day, after a medicine',
        'to_sell' => ':n days until you mean to sell (:day)', 'sell_today' => 'You mean to sell today', 'sell_past' => 'You meant to sell on :day',
    ],
    'show' => ['age' => 'Age', 'days' => 'Days on the farm', 'got_on' => 'Came on', 'per_kg' => 'Price of a kilo when bought', 'money_page' => 'The money of buying it', 'buy_page' => 'Everything bought that day', 'leave' => 'It died, was given away or eaten at home'],
    'paper' => ['list' => 'Fattening cattle', 'empty' => 'Nothing to show here.'],
    'settings' => ['title' => 'Settings of fattening', 'saved' => 'The settings are kept.', 'range' => ':from to :to days.', 'fields' => ['weigh_notice' => 'Tell me in the app when it is time to weigh', 'weigh_days' => 'Days between two weighings']],
    'done' => ['added' => ':name is on the list.', 'changed' => 'The facts are kept.', 'removed' => ':name is off the list.'],
    'errors' => [
        'lot' => 'This lot was not found. Choose one from the list.',
        'rows' => 'Write at least one animal.', 'price' => 'Write the price of this animal.', 'paid' => 'You cannot pay more than the price (:total).', 'party' => 'Choose or write the name of the seller when money stays due.', 'row' => 'Animal :n: :why',
        'undone' => 'This purchase was taken back already.', 'busy' => 'Weights, feed or something else is written for :names, so the purchase cannot be taken back as a whole. Take those back first. If only a price is wrong, take it back on the page of that price and write it again.',
        'day_later' => 'A day to come cannot be written.', 'day_old' => 'A weight of more than :n days ago cannot be written here.', 'changed' => ':names: somebody else has written a weight in the meantime. Look at it and write again.', 'not_yours' => 'This weight of :name was written by somebody else. Ask the owner to change it.',
    ],
    'notice' => ['title' => 'Time to weigh', 'body' => 'The last weighing was on :day. All animals can be written on one page.'],
    'audit' => ['changed' => ':who: facts of fattening changed', 'exported' => ':title: list downloaded (:format)', 'settings' => 'Settings of fattening changed'],
    'demo' => ['business' => 'Sample cattle fattening', 'lot' => 'Eid lot (sample)'],
];
