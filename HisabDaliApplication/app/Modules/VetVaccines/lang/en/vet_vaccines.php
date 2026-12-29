<?php

/** Vaccines of a vet clinic: given, the next days, the card, the sale of one (M78.03). Written by hand (batch 45). */
return [
    'title' => 'Vaccines',
    'new' => 'Vaccine given',
    'nav' => ['days' => 'Vaccine days', 'kinds' => 'After how long', 'goods' => 'Medicine and vaccines', 'sms' => 'SMS'],
    'lot' => 'Lot :no',
    'until' => 'good until :day',
    'schedule' => 'Vaccine of an animal: :animal',
    'fields' => ['animals' => 'Which animal', 'name' => 'Which vaccine', 'stock' => 'If it came from the clinic\'s stock', 'given_on' => 'Given on', 'next_on' => 'Next day', 'no_next' => 'This vaccine is not needed again', 'lot_word' => 'Lot number', 'by_name' => 'Given by', 'note' => 'Note'],
    'list' => [
        'over' => 'The day has passed', 'today' => 'Today', 'next' => 'Coming', 'give' => 'Given', 'call' => 'Call', 'none_today' => 'No vaccine is due today.', 'ahead' => 'How far ahead to show:', 'days' => ':n days',
        'none_yet' => 'No vaccine is written yet. When you write one with its next day, it is shown here by owner.',
        'waiting' => 'Given from the stock, no sale written yet: :n', 'waiting_help' => 'Put it on the bill of the visit, or write the sale from here. Only then the stock goes down.',
    ],
    'choose' => ['title' => 'Which animal got the vaccine', 'help' => 'Name or mobile of the owner, or tag', 'none' => 'No animal is written yet. Add the animal and its owner first.', 'new' => 'Add a new animal'],
    'form' => [
        'owner' => 'Owner: :name', 'planned' => 'it was due on :day', 'which' => 'Which animals', 'name_help' => 'In your own words. May be left empty when you choose from the stock.', 'stock_help' => 'When chosen, it can go on the bill of the visit or on a sale of its own. Lots that are out of date are not shown.',
        'next_help' => 'Left empty, it is set by your own list. If it is not on the list, no next day is written.', 'listed' => 'Your list:', 'more' => 'Lot, given by, note', 'lot_help' => 'Write it here when it did not come from the stock.', 'save' => 'Save',
        'vet' => 'Which vaccine, how much and when, the vet decides. Nothing is told here.',
    ],
    'show' => [
        'given' => 'Given on :day', 'planned' => 'Next day :day', 'dropped' => 'Not coming any more (it was due on :day)', 'count' => ':n together', 'with' => 'At the same time:', 'next' => 'Next day', 'no_next' => 'No next day is written.',
        'sold' => 'The sale is written:', 'not_sold' => 'Given from the stock, but no sale is written yet.', 'drop' => 'Not coming any more', 'restore' => 'Bring the day back', 'undo' => 'A mistake, take it back', 'move' => 'Another day',
    ],
    'sell' => [
        'title' => 'Sale of a vaccine', 'button' => 'Write the sale', 'help' => 'A vaccine is sold once: here, or on the bill of the visit.', 'qty' => 'How much', 'rate' => 'Price of one', 'day' => 'Which day', 'pay' => 'Money', 'pays' => ['now' => 'Got all of it', 'part' => 'Got a part', 'due' => 'Owed'],
        'amount' => 'How much you got', 'amount_help' => 'Only when you got a part', 'account' => 'Where the money came in', 'save' => 'Save the sale',
    ],
    'card' => ['title' => 'Vaccine card', 'button' => 'Vaccine card', 'print' => 'Print', 'reg' => 'Registration number :no', 'animal' => 'Animal', 'owner' => 'Owner', 'name' => 'Vaccine', 'given' => 'Given on', 'next' => 'Next day', 'lot' => 'Lot', 'by' => 'Given by', 'none' => 'No vaccine is written yet.'],
    'papers' => ['sale' => 'Vaccine of an animal'],
    'news' => ['title' => 'Vaccines are due today', 'today' => 'Vaccines due today: :n.', 'over' => 'Days that have passed: :n.'],
    'done' => ['given' => 'The vaccine is written.', 'undone' => 'It is taken back.', 'moved' => 'The day is changed.', 'dropped' => 'Taken off the list.', 'restored' => 'The day is on the list again.', 'sold' => 'The sale is written: :no'],
    'errors' => [
        'animals' => 'Please choose at least one animal.', 'one_owner' => 'Please choose animals of one owner at a time.', 'gone' => 'A vaccine cannot be written for an animal that is not there any more.', 'name' => 'Write which vaccine it was, or choose it from the stock.', 'stock' => 'The vaccine cannot be found in the stock. Please choose again.',
        'expired' => ':name, lot :lot: it is out of date on this day. It cannot be given from this lot.', 'next_on' => 'The next day has to be after the day it was given.', 'visit' => 'The visit is not of this owner, or it was called off.', 'not_open' => 'This day does not wait any more. Please look at the list again.', 'past' => 'Write today or a later day.',
        'not_given' => 'This vaccine was not given.', 'sold' => 'The sale of this vaccine is written already. Take back that sale or bill first.', 'qty' => 'Write how much it was.', 'amount' => 'The total is :total. Please write how much you got.', 'rows' => 'Please choose at least one vaccine.',
        'kind_taken' => ':name is on the list for this animal already.',
        'sms_gone' => 'There is no vaccine left on this day.', 'sms_told' => 'The owner was told of this day already.', 'sms_hour' => 'SMS go between 9 in the morning and 9 at night.', 'sms_empty' => 'No SMS are left. When you buy some, it can be sent.', 'sms_limit' => 'The limit of SMS for today or this month is reached.', 'sms_failed' => 'The SMS did not go. You may call instead.',
        'sms_no_mobile' => 'There is no mobile number.', 'sms_opted_out' => 'The owner does not want SMS.', 'sms_not_agreed' => 'The owner was not asked about SMS yet.',
    ],
    'audit' => ['given' => 'A vaccine was written: :animal', 'undone' => 'A vaccine was taken back: :animal', 'sold' => 'The sale of a vaccine was written: :no'],
];
