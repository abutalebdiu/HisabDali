<?php

// M69.03 The guest book. Started by hisab:crud hotel_guests, then by hand (batch 41).

return [
    'title' => 'Guest book',
    'singular' => 'Guest',
    'intro' => 'Who was in which room on which day. It starts with today.',
    'rule_police' => 'The Dhaka police told residential hotels to keep information of guests regularly (Jugantor, September 2026). Ask your police station what exactly is needed.',
    'fields' => [
        'name' => 'Name of the guest', 'room_id' => 'Room', 'age_group' => 'Adult or child', 'from' => 'Coming from', 'to' => 'Going to', 'why' => 'Why here', 'relation' => 'Relation to the first guest', 'nationality' => 'From which country', 'country' => 'Name of the country',
        'seen_kind' => 'Which paper you looked at', 'seen_same' => 'I compared it', 'signed' => 'Signed the paper register', 'form_d_on' => 'Sent on', 'adults' => 'Adults', 'children' => 'Children',
        'in' => 'Came', 'out' => 'Left', 'room' => 'Room', 'number' => 'Number of the paper', 'paper' => 'Which paper', 'code' => 'Booking',
    ],
    'options' => [
        'age_group' => ['adult' => 'Adult', 'child' => 'Child'],
        'why' => ['travel' => 'Travel', 'work' => 'Work', 'treatment' => 'Treatment', 'family' => 'Family', 'other' => 'Other'],
        'nationality' => ['bd' => 'Bangladesh', 'other' => 'Another country'],
    ],
    'help' => ['seen_kind' => 'Only which paper you looked at. Write no number.', 'relation' => 'Only if you like.', 'country' => 'For a foreign guest.', 'encrypted' => 'Name, from, to and relation are kept encrypted. Write no mobile number here.'],
    'list' => [
        'search' => 'Look for a name within these days', 'found' => ':n found with ":words"', 'clear' => 'Show everybody', 'none' => 'No guest is in the book for these days.', 'none_found' => 'Nobody with this name was found.', 'count' => ':n guests',
        'too_long' => 'A list can be :n days long at most. Choose fewer days.', 'print' => 'Print', 'numbers' => 'With numbers of papers', 'numbers_help' => 'Who takes a list with numbers and when is written down.', 'still' => 'in the house', 'said_with' => 'with numbers', 'private' => 'This list holds private information of people. Give it only to somebody who has the right to see it.',
    ],
    'stay' => [
        'title' => 'Guests', 'written' => ':n of :people are in the book', 'none' => 'Nobody is in the book yet.', 'add' => 'Write another guest', 'edit' => 'Change', 'left' => 'Left earlier', 'back' => 'Still here', 'left_at' => 'left :time', 'in_at' => 'came :time', 'first' => 'first guest', 'booker' => 'made the booking', 'saw' => 'looked at: :paper', 'same' => 'compared', 'signed' => 'signed', 'undo' => 'Checked in by mistake', 'undo_help' => 'Only a check-in of today can be taken back, while nothing is billed.', 'undo_button' => 'Take the check-in back', 'remove' => 'Written by mistake, delete', 'remove_help' => 'This row of the book goes for good.', 'road' => 'from :from, going to :to', 'road_from' => 'from :from', 'road_to' => 'going to :to',
    ],
    'form_d' => [
        'title' => 'Foreign guest: Form D', 'waits' => 'Form D is not marked as sent', 'sent' => 'Form D sent on :day', 'button' => 'It was sent', 'undo' => 'By mistake, take back',
        'rule' => 'The particulars of a foreign guest are taken on Form D on arrival and go to the Registration Officer within 24 hours; date, time and onward address are written on departure (Registration of Foreigners Rules 1966, rule 15; Foreigners Act 1946, section 7). Ask a lawyer or the police station whether the rules have changed. HisabDali does not send the form, you have to.',
        'news_title' => 'Look at Form D', 'news_body' => ':n foreign guests are here for more than :h hours and Form D is not marked as sent. If you sent it, tick it.',
    ],
    'new' => 'Write a guest', 'change' => 'Change a guest',
    'done' => ['added' => 'The guest is in the book.', 'changed' => 'It is changed.', 'removed' => 'The row is deleted.', 'left' => 'The time of leaving is written.', 'back' => 'The guest is in the house again.', 'form_d' => 'The day Form D was sent is written.', 'form_d_undone' => 'It is taken back.'],
    'errors' => [
        'first' => 'Write at least the name of the first guest.', 'name' => 'Write the name of this guest, or leave the row empty.', 'number_in_words' => 'Write no mobile number and no number of an identity paper here.', 'country' => 'Write from which country.', 'state' => 'This booking is ":state" now, so this cannot be done.', 'room' => 'This room does not belong to the booking.', 'many' => 'At most :n guests can be written for one booking.',
        'not_here' => 'This guest has not come yet. Check in first.', 'is_first' => 'The first guest cannot be deleted; you can change the name.', 'gone' => 'This guest has left, the row cannot be deleted any more.', 'not_foreign' => 'This is not a foreign guest.', 'form_day' => 'Look at the day: not before the guest came and not in the future.', 'last' => 'When everybody has left, check out.',
    ],
    'audit' => ['added' => 'A guest was written in the guest book', 'changed' => 'A row of the guest book was changed', 'removed' => 'A row of the guest book was deleted', 'left' => 'A guest left before the others', 'back' => 'The leaving of a guest was taken back', 'form_d' => 'Form D was marked as sent', 'form_d_undone' => 'The mark that Form D was sent was taken back', 'printed' => 'The list of guests was printed'],
];
