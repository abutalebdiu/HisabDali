<?php

// M68.01 Calendar and bookings of events. Added by hand (batch 40).

return [
    'title' => 'Calendar and bookings',
    'singular' => 'Booking',
    'new' => 'New booking',
    'outside' => 'At the customer\'s place',
    'hours' => ':from to :to',
    'hours_from' => 'from :from',
    'hours_to' => 'until :to',
    'schedule_title' => 'Event: :title (:code)',
    'hold_over' => 'The hold is over, the date is free',
    'n_guests' => ':n guests',
    'states' => ['held' => 'Date held', 'booked' => 'Booked', 'done' => 'Event over', 'cancelled' => 'Called off'],
    'occasions' => ['wedding' => 'Wedding', 'holud' => 'Gaye holud', 'boubhat' => 'Bou bhat', 'aqiqah' => 'Aqiqah', 'birthday' => 'Birthday', 'milad' => 'Milad', 'meeting' => 'Meeting', 'other' => 'Other'],
    'wants' => ['hall' => 'Hall', 'food' => 'Food', 'decor' => 'Decoration'],
    'units' => ['per_guest' => 'For each guest', 'fixed' => 'Fixed'],
    'lines' => ['hall' => ':hall, :shift'],
    'weekdays' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
    'nav' => ['calendar' => 'Calendar', 'list' => 'List of bookings', 'money' => 'Advance and dues', 'halls' => 'Halls and shifts', 'packages' => 'Packages', 'settings' => 'Days shut and settings'],
    'home' => ['cost' => 'Write a cost', 'coming' => 'Events today and coming'],

    'fields' => [
        'party_id' => 'Customer', 'name' => 'Name of the customer', 'mobile' => 'Mobile', 'title' => 'What event', 'occasion' => 'Occasion', 'wants' => 'What is wanted', 'hall_id' => 'Where', 'place' => 'Where the place is', 'event_on' => 'Day of the event', 'shift_id' => 'Shift',
        'starts_at' => 'From', 'ends_at' => 'Until', 'guests' => 'Guests expected', 'charged_guests' => 'Guests that are charged', 'held_until' => 'Hold the date until', 'note' => 'Note', 'hall_rate' => 'Rent of the hall', 'package_id' => 'Package', 'rate' => 'Price', 'extra' => 'What else', 'unit' => 'How', 'qty' => 'How many',
        'discount_value' => 'Discount', 'discount_type' => 'Kind of discount', 'paid' => 'Money received now', 'account_id' => 'Received in', 'reason' => 'Reason', 'fits' => 'More guests than fit', 'hold' => 'Only hold the date', 'day' => 'Day', 'words' => 'Why it is shut', 'outside_most' => 'Events outside at the same time', 'remind_days' => 'Remind how many days before',
    ],
    'discount_types' => ['amount' => 'Taka', 'percent' => 'Percent'],

    'calendar' => [
        'title' => 'Calendar', 'prev' => 'Month before', 'next' => 'Next month', 'all_halls' => 'All halls', 'show' => 'Show', 'free' => 'Free', 'held' => 'Held', 'booked' => 'Booked', 'outside' => 'Outside', 'shut' => 'Shut: :words',
        'ask' => 'Is this day free?', 'ask_button' => 'Look', 'answer' => 'On :day', 'fits_not' => 'Fits :n, there are more guests', 'fits' => 'Fits :n', 'take' => 'Take the booking', 'outside_n' => 'There are :n events outside that day.', 'outside_none' => 'There is no event outside that day.', 'outside_most' => 'You wrote that you take at most :n at the same time.',
        'nothing_free' => 'No hall is free that day.', 'no_halls' => 'No hall is written yet. If you have halls, write them; without them you can take bookings at the customer\'s place.', 'no_shifts' => 'No shift is written yet. Write the shifts before you book a hall.', 'halls_link' => 'Write halls and shifts', 'press' => 'Press a free place to start a booking.',
    ],

    'list' => [
        'tabs' => ['coming' => 'Coming', 'past' => 'Over, not billed', 'held' => 'Held', 'done' => 'Done', 'cancelled' => 'Called off'], 'search' => 'Name, mobile or number', 'none' => 'Nothing here.', 'left' => ':sum left', 'until' => 'Held until :day', 'today' => 'Today',
    ],

    'form' => [
        'customer' => 'Who books', 'find' => 'Find by name or mobile', 'nobody' => 'Nobody found. Write the name below.', 'other' => 'Somebody else', 'same' => 'Yes, this is the person', 'event' => 'The event', 'title_hint' => 'For example: wedding of Mr Hasan\'s daughter', 'charged_help' => 'Empty = every guest is charged.', 'place_help' => 'Only when it is at the customer\'s place. It is kept encrypted.', 'own_times' => 'Own times, if any',
        'what' => 'What is in it', 'packages' => 'Menu and decoration', 'packages_none' => 'No package is written yet.', 'extras' => 'And also', 'extra_hint' => 'For example: generator, more chairs', 'rate_help' => 'Empty = the price of the list.', 'rate_no' => 'The price of the list is used. Another price needs its own permission.', 'more' => 'More rows', 'discount' => 'Discount and note', 'discount_help' => 'The owner sets how much discount you may give.',
        'hold' => 'Not sure yet?', 'hold_help' => 'If it is not booked by then, the date is free again by itself.', 'money' => 'Advance', 'money_help' => 'When money is taken, the date is booked at once.', 'save' => 'Save the booking', 'fits' => 'Yes, I know that there is less room', 'gone' => 'Leave out', 'agreed' => 'What was agreed', 'change' => 'Change the booking', 'look' => 'See what changes', 'sure' => 'Yes, save it like this', 'add' => 'Add more', 'why' => 'Why it changed (may stay empty)', 'hall_new' => 'With another hall or shift, the rent of the list is used.',
        'no_prices' => 'Prices are not shown on your page.',
    ],
    'preview' => ['title' => 'What changes when you save', 'nothing' => 'Day, place, guests and money stay the same.', 'was' => 'Was', 'will' => 'Will be'],
    'snap' => ['day' => 'Day', 'shift' => 'Shift', 'hall' => 'Place', 'guests' => 'Guests', 'charged' => 'Guests charged', 'total' => 'Total'],

    'show' => [
        'day' => 'Day', 'where' => 'Where', 'guests' => 'Guests', 'charged' => ':n guests are charged', 'wants' => 'Wanted', 'held' => 'The date is held until :day. If it is not booked by then, it is free again.', 'over' => 'The hold is over. Somebody else can take this date now.', 'book' => 'Book it', 'change' => 'Change', 'release' => 'Let the date go', 'release_save' => 'Let it go', 'sheet' => 'Booking sheet', 'kitchen' => 'Sheet for kitchen and decoration', 'costs' => 'Costs of this event',
        'lines' => 'What was agreed', 'no_rent' => 'The rent of the hall is not written yet.', 'goods' => 'In all', 'discount' => 'Discount', 'history' => 'What was changed', 'from_to' => ':what: :from → :to', 'customer' => 'Page of the customer', 'by' => 'Written by :name, :day', 'cancelled' => 'Called off because: :reason', 'bill_waits' => 'The day of the event is over. Make the bill to finish it.', 'empty_place' => 'not written',
    ],
    'control' => 'For a social event such as a wedding, birthday or aqiqah with more than :n guests, the host asks the DC or UNO for permission beforehand and pays 25 taka into the treasury for each guest above that (Guest Control Order, 1984; source: Prothom Alo, 27 June 2026). Religious gatherings are exempt. Please confirm this with a lawyer.',

    'sheet' => ['title' => 'Booking sheet', 'kitchen' => 'Sheet for kitchen and decoration', 'customer' => 'Customer', 'rules' => 'Terms of the booking', 'sign' => 'Signature of the customer', 'sign_us' => 'For us', 'back' => 'Booking', 'vat' => 'VAT', 'total' => 'Total', 'paid' => 'Received', 'left' => 'Left', 'note' => 'Note', 'place' => 'Address'],

    'settings' => ['title' => 'Days shut and settings', 'shut' => 'Days you are shut', 'shut_help' => 'No new booking can be taken for these days. Bookings that are there stay as they are.', 'shut_add' => 'Write it as shut', 'open' => 'Open again', 'shut_none' => 'No day is written as shut.', 'outside_help' => 'How many events you can do at customers\' places on one day at the same time. Empty = no limit.', 'remind_help' => 'The app only tells the number, no names.', 'save' => 'Save', 'rules' => 'Rules on advance and calling off', 'usual' => 'Shut'],

    'done' => ['created' => 'The booking is saved.', 'held' => 'The date is held.', 'changed' => 'The booking is changed.', 'booked' => 'It is booked.', 'released' => 'The date is free again.', 'settings' => 'The settings are saved.', 'shut' => 'The day is written as shut.', 'opened' => 'The day is open again.', 'outside' => 'Mind: there are :n more events outside that day.'],
    'news' => ['title' => 'Events', 'today' => 'Events today: :n.', 'soon' => 'Events in :days days: :n.', 'holds' => 'Dates held until today: :n.'],
    'papers' => ['hold_over' => 'The hold is over'],
    'audit' => ['created' => 'Booking :code taken', 'changed' => 'Booking :code changed'],

    'errors' => [
        'number_in_words' => 'No mobile number here; write it in the field of the customer.', 'form' => 'Open the page again and try once more.', 'day' => 'Write the day of the event.', 'day_far' => 'That day is far away. Please check it.', 'title' => 'Say in a few words what event it is.', 'hall' => 'Choose the hall.', 'shift' => 'Choose the shift.', 'state' => 'This booking is ":state" now, so this cannot be done.',
        'taken' => ':hall is already taken on :day (:shift, :code). Choose another day, hall or shift.', 'taken_held' => ':hall is held for somebody on :day (:shift, :code, until :until). Choose another day, hall or shift.', 'outside_full' => 'There is no room for another event outside at that time on :day (at most :n).', 'shut' => ':day is written as shut: :words.', 'shut_many' => 'Many days are written already. Remove some old ones.',
        'fits' => ':hall fits :n, there are :guests guests. Tick below if you take it all the same.', 'held_until' => 'Write until when the date is held: from today to the day of the event.', 'package' => 'This package is not offered now.', 'packages_many' => 'At most :n packages in one booking.', 'extras_many' => 'That is too much for one booking (at most :n).', 'extra_name' => 'Write what it is.', 'price_right' => ':name: another price than that of the list needs its own permission.', 'rate' => ':name: please check the price.', 'discount_over' => 'The discount cannot be more than the whole price.',
        'party_customer' => 'This customer was not found.', 'party_name' => 'Write the name of the customer.', 'party_same_person' => 'This mobile number belongs to :name. Tick if it is the same person, or correct the number.', 'party_same_name' => 'There is somebody named :name. Find and choose that person, or give a mobile number for somebody new.', 'no_shut_day' => 'Write the day.',
    ],
];
