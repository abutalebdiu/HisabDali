<?php

/* M81 The rules of booking a service, /admin/settings/services. Added by hand (batch 22). */
return [
    'title' => 'Rules of service booking',
    'intro' => 'Times, limits of prices and SMS of service booking. A change counts for new bookings only.',
    'only' => 'You can look at them but not change them.',
    'saved' => 'The rules of service booking are saved.',
    'start' => 'Starts at :value.',
    'now' => 'How buyers see them now',
    'later' => 'Commission, fees, the cost of cancelling, police clearance and ratings will come to this page later.',
    'sms_today' => 'HisabDali pays for every SMS. Sent today: :count.',
    'groups' => [
        'taking' => ['title' => 'Taking bookings', 'text' => 'How far ahead and how short before the time people can book, and how many minutes a provider has to answer.'],
        'times' => ['title' => 'Times of the day', 'text' => 'Buyers pick one of these; providers tick those in which they are free.'],
        'limits' => ['title' => 'Limits of prices', 'text' => 'Providers set their own prices. You can switch limits on here. All are off at the start, and none can be on without a number.'],
        'sms' => ['title' => 'SMS', 'text' => 'News in the app always goes out. SMS are switched on one by one.'],
    ],
    'fields' => [
        'open' => 'New bookings are taken', 'confirm_minutes' => 'Minutes a provider has to answer', 'days_ahead' => 'How many days ahead people can book', 'lead_hours' => 'At least so many hours before the work',
        'quantity_max' => 'Most in one booking', 'photos_max' => 'Most pictures of the problem', 'warranty_days' => 'Warranty on the work (days)', 'slots' => 'Times of the day',
        'limits_on' => 'Limits of prices are on', 'suggest_on' => 'Show suggested prices', 'visit_limit_on' => 'Limit of the visit charge is on', 'visit_max' => 'Highest visit charge (Tk)',
        'sms_confirmed' => 'SMS to the buyer when it is confirmed', 'sms_pick' => 'SMS to the buyer when another provider must be picked', 'sms_new' => 'SMS to the provider when a booking comes', 'sms_daily_max' => 'Most SMS in a day',
    ],
    'help' => [
        'open' => 'Off: the pages of services stay, but nobody can book.',
        'confirm_minutes' => 'Without an answer by then the buyer can pick another provider.',
        'lead_hours' => 'For example 2: work at 11 cannot be booked after 9.',
        'warranty_days' => 'Counts where neither the service nor its kind has days of its own. 0 means no warranty.',
        'slots' => 'One on each line, by the 24-hour clock, for example 09-11 or 14-16. They may not overlap. When you take one away, the ticks of providers for it no longer count; earlier bookings stay.',
        'limits_on' => 'Providers cannot ask less or more than what is written at the kind or the option.',
        'suggest_on' => 'Providers see the suggested price of an option while they set their own.',
        'visit_limit_on' => 'A kind with an amount of its own goes by that, the others by the one below.',
        'visit_max' => 'While the limit is on, providers cannot ask more for a visit.',
        'sms_pick' => 'When the provider says no, does not answer in time or withdraws later.',
        'sms_daily_max' => 'Beyond this no SMS goes out that day; news in the app still does.',
    ],
    'errors' => [
        'slots' => 'Write each time like 09-11, at most 12 of them.',
        'slots_cross' => 'One time overlaps another.',
        'limits_empty' => 'Write a lowest or highest price at a kind or an option first, then switch it on.',
        'suggest_empty' => 'Write a suggested price at an option first, then switch it on.',
        'visit_empty' => 'Write the highest visit charge first, then switch it on.',
        'no_gateway' => 'This server cannot send SMS yet, so this cannot be switched on.',
    ],
    'audit' => ['saved' => 'The rules of service booking were changed (:count)'],
];
