<?php

// M69.03 Check-in and check-out (/panel/hotel_desk). By hand (batch 41).

return [
    'title' => 'Check-in and check-out',
    'intro' => 'Who comes today, who leaves, and who is in which room now.',
    'walk_in' => 'Here without a booking',
    'coming' => 'Coming today', 'no_coming' => 'Nobody should come today.', 'late' => 'should have come on :day',
    'leaving' => 'Leaving today', 'no_leaving' => 'Nobody should leave today.', 'over' => 'should have left on :day',
    'here' => 'In the house now', 'no_here' => 'Nobody is in the house now.', 'until' => 'until :day',
    'rooms' => 'Room :rooms', 'nights' => ':n nights', 'dirty' => 'Room :rooms is not marked as clean yet.', 'cleaning' => 'Look at the cleaning',
    'check_in' => 'Check in', 'check_out' => 'Check out', 'not_come' => 'Did not come', 'book' => 'Guest book', 'open' => 'Open the booking', 'form_d' => 'Form D open: :n',
    'in' => [
        'title' => 'Check in: :name', 'back' => 'Back to check-in and check-out', 'help' => 'Write at least the name of the first guest. The others can be written later.', 'people' => 'How many came', 'booked' => 'booked for :people', 'first' => 'First guest', 'other' => 'Guest :n', 'button' => 'Check in', 'more' => 'Room for another guest', 'more_words' => 'What else can be written', 'fits' => 'More people, they stay all the same',
        'early' => 'The booking is for :day.',
    ],
    'done' => ['in' => 'Checked in.', 'undone' => 'The check-in is taken back.'],
    'errors' => [
        'undo_billed' => 'Something of this stay is billed. Take the bill back first.', 'less' => ':written are in the book, so fewer cannot have come.',
    ],
    'audit' => ['in' => 'Checked in', 'undone' => 'The check-in was taken back'],
];
