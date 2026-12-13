<?php

// M07.02 Wage payments. Messages: SRS R1 Part 3b M07.02 section 8.
return [
    'title' => 'Wage payments',
    'singular' => 'wage payment',
    'intro' => 'Every amount paid to a worker. What they are owed goes down as soon as you pay.',
    'new' => 'Pay wages',
    'back' => 'Back to wage payments',
    'save' => 'Record payment',
    'total_paid' => 'Paid in all',
    'search_placeholder' => 'Worker name',
    'none_yet' => 'No wages paid yet.',
    'reversed_badge' => 'Reversed',
    'with_row' => 'With attendance',
    'show_title' => 'Wages to :name',
    'written_by' => 'Recorded by :name',
    'open_worker' => 'Worker page',
    'reverse_title' => 'Reverse payment',
    'reverse_button' => 'Reverse it',
    'fields' => [
        'party_id' => 'Worker',
        'paid_on' => 'Date',
        'amount' => 'Amount',
        'account_id' => 'Paid from',
        'attendance_id' => 'With attendance',
        'notes' => 'Note',
    ],
    'help' => [
        'amount' => 'Starts at the whole amount owed; change it to pay less.',
        'reverse' => 'Once reversed, the amount shows as owed again. Give a reason.',
    ],
    'tips_title' => 'Good to know',
    'tips' => [
        'You cannot pay more than is owed as wages.',
        'Pick where the money came from (cash, bank, bKash/Nagad) so the cash in hand adds up.',
    ],
    // Messages
    'more_than_owed' => ':name is owed :owed. You cannot pay more than that as wages.',
    'paid' => ':amount paid to :name; :owed still owed',
    'linked_to_attendance' => 'This payment was made with an attendance entry; open that entry to change it',
    'already_reversed' => 'This payment is already reversed.',
    'reversed' => 'Payment reversed; the amount shows as owed again',
    'memo' => 'Wages paid to :name',
    'paid_with_row' => 'Paid with the attendance entry',
    'audit_paid' => ':amount wages paid to :name',
    'audit_reversed' => ':amount paid to :name reversed',
];
