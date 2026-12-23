<?php

// M46.03 Deliveries of printing jobs. Added by hand (batch 29).

return [
    'title' => 'Deliveries',
    'number' => 'Slip :n',
    'add' => 'Write a delivery',
    'save' => 'Save the delivery',
    'back' => 'Take this delivery back',
    'taken_back' => 'Taken back: :why',
    'search' => 'Job, customer, number of the slip or the courier',
    'none' => 'Nothing has to go out now.',
    'sum' => ':given of :all handed over',
    'left' => ':n left',
    'packets' => ':n packets',
    'was_last' => 'this was the last one',
    'owed' => 'The customer still owes :sum for this job.',
    'owed_no_bill' => 'The price of this job is :sum. No advance and no bill is written yet.',
    'parts' => ['late' => 'Past the day', 'today' => 'Due today', 'waiting' => 'Ready and waiting', 'found' => 'Found'],
    'out' => 'Handed over in the last :n days',
    'ways' => ['customer' => 'Taken by the customer', 'own' => 'By our own people', 'courier' => 'Courier', 'other' => 'Another way'],
    'fields' => ['form_key' => 'Form', 'given_on' => 'Day', 'pieces' => 'How many pieces', 'packets' => 'Packets', 'way' => 'How', 'taken_by' => 'Who took it', 'courier_no' => 'Number of the courier', 'place' => 'Where to', 'note' => 'Note', 'last' => 'This is the last delivery', 'over_yes' => 'More than ordered goes out, that is right', 'due_yes' => 'It goes out although money is due'],
    'help' => ['courier_no' => 'Name of the courier and number of the receipt', 'last' => 'Nothing more will go out, even if it is fewer than ordered'],
    'slip' => ['title' => 'Delivery slip', 'open' => 'Print the slip', 'customer' => 'Customer', 'job' => 'Job', 'ordered' => 'Ordered', 'before' => 'Before', 'now' => 'This time', 'left' => 'Left', 'cancelled' => 'Cancelled'],
    'done' => ['given' => ':n is written down.', 'back' => ':n is taken back.'],
    'audit' => ['created' => 'Printing job :code: :n, :pieces pieces handed over', 'cancelled' => 'Printing job :code: :n taken back'],
];
