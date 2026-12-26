<?php

// M57.04 Eggs of a poultry farm. Added by hand (batch 35).

return [
    'title' => 'Eggs',
    'intro' => 'How many eggs each flock gave. Write morning and evening apart; if you pick up once a day, use either field.',
    'days_title' => 'Eggs by day',
    'today' => 'Today', 'before' => 'Day before', 'after' => 'Day after',
    'n_eggs' => ':n', 'n_trays' => ':n trays',
    'tray_note' => 'A tray is taken as :n eggs. If you do not count trays, write all eggs in the "loose" field.',
    'times' => ['morning' => 'Morning', 'evening' => 'Evening'],
    'fields' => [
        'day' => 'Date', 'rows' => 'Number of eggs', 'trays' => 'Trays', 'loose' => 'Loose eggs', 'broken' => 'Broken', 'small' => 'Of these small or odd', 'what' => 'What happened', 'done_on' => 'Date', 'note' => 'Note',
        'pieces' => 'How many', 'wait_ok' => 'I know this and write it all the same', 'wait_reason' => 'Why', 'form_key' => 'Form', 'flock' => 'Flock',
    ],
    'day_sum' => 'On this day', 'good' => 'good', 'broken_n' => ':n broken', 'small_n' => ':n small',
    'share' => ':n of 100 hens', 'share_help' => 'Eggs, broken ones too, for every 100 birds that were there that day.', 'birds' => ':n birds',
    'more_than_birds' => 'More eggs than birds are written here. Please count once more.',
    'line' => 'Last :n days', 'line_said' => 'Eggs of 100 birds in the last :n days: lowest :low, highest :high.',
    'others' => 'Written on another page: :list. They are in the sum too.',
    'wait' => 'The days after a medicine run until :day. Keep the eggs of this flock apart and do not sell them now.',
    'closed' => 'This flock is finished. Nothing can be changed here any more.',
    'too_old' => 'This day is long ago, so it can only be looked at here.',
    'none' => 'No flock that lays eggs is running. Layer, Sonali, duck and breeder flocks come here when you take them in.',
    'add_flock' => 'Take in a flock',
    'now_there' => 'Written now: :said',
    'save' => 'Save the eggs',
    'saved' => 'Written.', 'nothing_new' => 'There was nothing new to write.', 'taken_back' => 'Taken back.', 'count_right' => 'The count is right. Nothing had to change.',
    'fixed_here' => 'Put right on the sheet',

    'hand' => 'In hand', 'hand_minus' => ':n more went out than were written in. Count them once and it will be right.',
    'hand_from' => ['picked' => 'picked up', 'sold' => 'sold', 'home' => 'eaten', 'given' => 'given', 'broken' => 'broken later', 'counted' => 'put right by counting'],
    'sell' => 'Write a sale of eggs',
    'gone_title' => 'Eaten, given, broken or counted',
    'gone_help' => 'What happened to eggs after they were picked up. After a count, the number in hand is what you counted.',
    'gone' => ['broken' => 'Broke later', 'home' => 'Eaten at home', 'give' => 'Given to somebody', 'count' => 'Counted, there are now'],
    'moves' => ['broken' => 'Broke later', 'count' => 'Counted'],
    'moves_title' => 'Last broken and counted', 'move_count' => ':found found (:diff)', 'more' => ':n more', 'less' => ':n fewer',
    'cancel' => 'Take back',
    'wait_gone' => 'The days after a medicine run for a flock. To eat or give eggs all the same, tick here and write why.',

    'columns' => ['day' => 'Date', 'name' => 'Flock', 'good' => 'Good eggs', 'trays' => 'In trays', 'broken' => 'Broken', 'small' => 'Small', 'birds' => 'Birds', 'share' => 'Of 100 hens'],
    'all' => 'All together', 'all_flocks' => 'All flocks', 'no_days' => 'No eggs are written in this time.',
    'errors' => [
        'not_yours' => ':name: somebody else wrote :n eggs here. You cannot change it. Leave the number as it was and tell them.',
        'day' => 'Eggs of this day cannot be written on this page.', 'changed' => ':name: somebody else wrote here after you opened the page. Look at the numbers of now and write again.',
        'small' => 'There cannot be more small eggs than good eggs.', 'pieces' => 'Write how many eggs.', 'not_there' => 'By the records :n are in hand. If there are more, count them first.',
    ],
    'audit' => ['broken' => 'Eggs written as broken: :n', 'count' => 'Eggs counted: :n', 'cancelled' => 'A row of eggs was taken back: :what'],
];
