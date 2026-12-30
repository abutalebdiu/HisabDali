<?php

// M50.06 Gate book. Started by "php artisan hisab:crud gate_book", then by hand (batch 51).

return [
    'title' => 'Gate book',
    'singular' => 'Gate book line',
    'office' => 'Office of the association',
    'role' => 'Gate duty',
    'help' => 'Who came, to which flat, when they came in and when they left.',

    'nav' => ['index' => 'Today', 'days' => 'Earlier days', 'settings' => 'Settings'],

    'fields' => [
        'flat' => 'Where to', 'kind' => 'Who came', 'name' => 'Name', 'mobile' => 'Mobile (may stay empty)', 'people' => 'How many people', 'time' => 'Came in at', 'out' => 'Left at',
        'no_mobile' => 'Take the mobile number away', 'reason' => 'Why you change it', 'days' => 'Days a line is kept', 'ask' => 'Whom a visitor may ask', 'form_key' => 'Form',
    ],
    'options' => ['kind' => ['guest' => 'Guest', 'delivery' => 'Delivery', 'worker' => 'Repair or household worker', 'other' => 'Other']],

    'form' => [
        'new' => 'Write who came', 'save' => 'Write it down',
        'name_help' => 'Only the name. Never write the number of an NID or another paper.',
        'earlier' => 'Came in a little earlier?', 'time_help' => 'Leave it empty for now. The time may lie :n hours back at most.',
        'edit' => 'Correct a line', 'mobile_kept' => 'Written now: :end. Leave it empty to keep it.', 'time_edit' => 'Give the right time if this one is wrong.',
        'reason_help' => 'Needed unless you wrote this line yourself today.',
        'remove_title' => 'Take this line away', 'remove_help' => 'The name and the number go and cannot be brought back. Only that somebody came stays written.', 'remove' => 'Take away', 'remove_reason' => 'Why you take it away',
    ],

    'list' => [
        'inside' => 'Inside now', 'inside_none' => 'Nobody is inside now.', 'today' => 'Written today', 'today_none' => 'Nothing is written today yet.', 'days_none' => 'No lines found.',
        'in' => 'In :time', 'out' => 'Out :time', 'not_written' => 'The time they left was not written', 'removed' => 'This line was taken away', 'people' => ':n people', 'reason' => 'Reason: :reason',
        'edit' => 'Correct', 'left' => 'Left', 'back' => 'A mistake, still inside', 'number' => 'See the whole number',
        'day' => 'Which day', 'flat' => 'Where they went', 'all' => 'All', 'look' => 'Show', 'print' => 'Print the list of this day', 'kept' => 'Lines of :days days are kept here. Older ones are deleted by themselves every night.',
    ],
    'print_mobile' => 'End of the mobile',
    'figures' => ['inside' => 'Inside now', 'in' => 'Came today', 'out' => 'Left today'],

    'number' => ['title' => 'Whole mobile number', 'help' => 'That you saw this number is now written in the change log. Use it only when needed and give it to nobody else.', 'call' => 'Call', 'back' => 'Back to the book'],

    'off' => [
        'what' => 'Here you can write who came to the gate, which flat they went to, when they came in and when they left: on a phone in place of a paper book.',
        'points' => [
            'What is written: the name, which flat, how many people, when they came and left. A mobile number only if they give it.',
            'What is not written: a photo, the number of an NID or another paper, why they came.',
            'Names and numbers are kept encrypted and are deleted by themselves after the days you set.',
            'The guard sees only the lines of today, with the last three digits of a mobile.',
        ],
        'open' => 'Switch on', 'others' => 'The gate book is not switched on yet. The owner or a manager can switch it on from this page.',
        'left_title' => 'Older lines are still here', 'left' => ':n older lines are kept. They go by themselves after their days; you can also delete them all now.',
    ],

    'settings' => [
        'title' => 'Settings of the gate book', 'save' => 'Save', 'days_help' => ':min to :max days. With fewer days, older lines are deleted tonight.', 'ask_help' => 'For example the office of the association or the secretary of the committee. It stands on the notice for the gate.',
        'guard_title' => 'Let the guard write', 'guard' => 'Give the role ":role" when you add a member of staff. With this role only the gate book can be written; no page with money opens.', 'guard_link' => 'List of staff',
        'close_title' => 'Switch the gate book off', 'close_help' => 'Then nobody can write or see it. What is written goes by itself after its days.', 'wipe' => 'Delete every line now (they cannot be brought back)', 'close' => 'Switch off', 'wipe_only' => 'Delete every line',
    ],

    'notice' => [
        'title' => 'Notice of the gate book', 'heading' => 'We write down who comes here', 'help' => 'Hang it at the gate, so that whoever comes knows what is written.', 'draft' => 'A first text, a lawyer will look at it', 'print' => 'Print the notice',
        'lines' => [
            'what' => 'What is written: your name, which flat you go to, how many people, when you come and leave. Giving a mobile number is up to you. No photo or NID is taken.',
            'why' => 'Why: for the safety of the building and to know who is inside. It is not kept for anything else.',
            'long' => 'How long it is kept: :days days. Then it is deleted by itself.',
            'who' => 'Who sees it: whoever is on duty at the gate, and those of the association who have the right to see this book.',
            'ask' => 'To ask about it, correct it or have it deleted: :ask.',
        ],
    ],

    'done' => ['in' => 'Written down.', 'out' => 'The time they left is written.', 'back' => 'Shown as inside again.', 'changed' => 'Corrected.', 'removed' => 'The name and the number are gone.', 'opened' => 'The gate book is on.', 'saved' => 'Saved.', 'closed' => 'The gate book is off.', 'wiped' => 'The gate book is off and :n lines were deleted.'],

    'errors' => [
        'off' => 'The gate book is not switched on.',
        'flat' => 'Choose a flat or the office of the association from the list.',
        'time' => 'That is more than :n hours ago. Give the right time or leave it empty.',
        'clock' => 'Write the time like this: 09:30 or 21:30',
        'after_out' => 'They cannot come in after the time they left.',
        'removed' => 'This line was taken away.',
        'not_written' => 'Too much time has gone by to write when they left.',
        'not_yours' => 'You cannot change this line. Whoever wrote it can on the same day; later somebody of the association who has the right.',
        'reason' => 'Write a reason, at least 3 letters.',
        'no_mobile' => 'There is no mobile number in this line.',
        'many' => 'Many numbers were looked at within an hour. Try again in :minutes minutes.',
        'number_in_words' => 'Write no number here. A mobile has its own box, and the number of an NID is not kept.',
        'number_in_ask' => 'Write no number here, only whom to go to.',
    ],

    'audit' => [
        'opened' => 'The gate book was switched on', 'closed' => 'The gate book was switched off', 'wiped' => ':n lines of the gate book were deleted', 'role_made' => 'The role "Gate duty" was made',
        'changed' => 'A line of the gate book was corrected', 'removed' => 'The name and number of a line of the gate book were taken away', 'number_seen' => 'A whole mobile number of the gate book was looked at', 'printed' => 'The list of a day of the gate book was printed',
    ],
];
