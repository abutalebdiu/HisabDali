<?php

/** M59.04 Sales of fattened animals. Added by hand (batch 36). */
return [
    'title' => 'Sales of fattened animals', 'one' => 'Sale of animals', 'new' => 'Write a sale', 'done' => 'The sale is written.', 'undo' => 'Take the sale back', 'undone' => 'The sale is taken back. The animal is on the farm again and its booking stands as before.',
    'is_undone' => 'This sale was taken back: :why', 'one_undone' => 'taken back',
    'none' => 'No sale is written for this time.', 'no_animals' => 'No animal is written on the farm now.', 'from' => 'From', 'to' => 'To', 'buyer' => 'Buyer',
    'sold_n' => 'Animals sold', 'n_animals' => ':n animals', 'kilos' => ':kg kg at :rate a kilo', 'per_kilo' => 'Price of a kilo', 'total' => 'Price in all', 'still' => 'Still to come', 'left_then' => ':sum owed then', 'debtors' => 'Who owes now', 'owes_now' => ':who owes :sum in all now.', 'take' => 'Money taken',
    'more_animals' => 'More animals to this buyer', 'sell_this' => 'Write a sale', 'sold_on' => 'Sold on :day', 'hand' => 'The buyer took it', 'handed_done' => 'Written: the buyer took the animal.',
    'booked_by' => 'Booked by :who, :sum paid ahead', 'agreed' => 'price agreed :sum', 'waits' => 'Days after a medicine run until :day', 'waited' => 'Sold in the days after a medicine (until :day). Reason: :why',
    'ad' => 'Put an ad on the site', 'ad_title' => 'for sale',
    'places' => ['haat' => 'At a haat', 'online' => 'Online', 'farm' => 'From the farm', 'other' => 'Somewhere else'],
    'pays' => ['now' => 'All money came', 'part' => 'Some money came', 'due' => 'Pays later'],
    'parts' => ['animals' => 'Which animal at what price', 'buyer' => 'To whom, and the money', 'costs' => 'What the sale cost', 'keep' => 'Sold, but stays on the farm'],
    'fields' => [
        'rows' => 'Animals', 'price' => 'Price (taka)', 'kg' => 'Weight if weighed (kg)', 'done_on' => 'Day', 'place' => 'Where', 'place_words' => 'Name of the haat or place', 'party_id' => 'Buyer', 'party_name' => 'Or the name of a new buyer', 'pay' => 'Money', 'paid' => 'How much came (if some)', 'payment_account_id' => 'Money into',
        'toll' => 'Toll of the haat', 'broker' => 'Broker', 'transport' => 'Carriage', 'keep_until' => 'Stays until', 'keep_words' => 'Who feeds it, what was agreed', 'handed_on' => 'Taken on', 'booked_ok' => 'I know, and sell to another buyer', 'wait_ok' => 'I sell before the days after the medicine are over', 'wait_reason' => 'Why now', 'note' => 'Note', 'reason' => 'Why it is taken back',
    ],
    'help' => [
        'animals' => 'Write a price only beside the animal that was sold.', 'advance' => 'Booking money of the buyer is taken off by itself. Below, say what happens with the rest.', 'costs' => 'What you paid yourself. For several animals it is shared by their price.',
        'keep' => 'For example the day before Eid. Leave it empty if it is gone.', 'keep_words' => 'Feeding after the sale is no longer written on this animal.', 'ad' => 'It opens the form; nothing goes out unless you send it. Pictures and price are given there.', 'undo' => 'Animal, money and booking go back together.',
    ],
    'stay' => ['title' => 'Sold and still on the farm', 'until' => 'Stays on the farm until :day', 'handed' => 'Taken by the buyer on :day'],
    'receipt' => ['title' => 'Receipt', 'open' => 'Print the receipt', 'cancelled' => 'Taken back', 'seller' => 'Written by'],
    'message' => ['title' => 'Text for the buyer', 'copy' => 'Copy', 'copied' => 'Copied', 'day' => 'Date :day', 'total' => 'In all :sum', 'advance' => 'Less booking money :sum', 'paid' => 'Received :sum', 'due' => 'Still to pay :sum', 'all_paid' => 'All paid', 'keep' => 'Stays on our farm until :day'],
    'columns' => ['day' => 'Day', 'animal' => 'Animal', 'place' => 'Where', 'buyer' => 'Buyer', 'kg' => 'Kg', 'price' => 'Price', 'advance' => 'From booking money', 'paid' => 'Paid then', 'due' => 'Owed then', 'costs' => 'Cost of the sale', 'sum' => 'Total'],
    'errors' => [
        'rows' => 'Write the price of the animal that was sold', 'price' => 'Write the price', 'twice' => 'The same animal is written twice', 'too_many' => 'Up to :n animals at a time', 'paid' => 'After the booking money :total is to be paid. It cannot be more.', 'party' => 'If money is owed the buyer needs a name',
        'booked' => 'Booked already: :names. Tick below if you sell to somebody else, and settle the booking money later.', 'undone' => 'This sale was taken back already', 'handed' => 'This animal is not on the farm any more', 'hand_day' => 'The day cannot be before the sale',
    ],
    'audit' => ['handed' => 'The buyer took :name'],
];
