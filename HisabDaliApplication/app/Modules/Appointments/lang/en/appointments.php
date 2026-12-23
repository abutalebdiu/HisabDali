<?php

// M42.02 Appointments and queue of a salon (/panel/appointments). Added by hand (batch 26).

return [
    'title' => 'Appointments and queue',
    'intro' => 'Who comes when today, who is waiting and whose work is going on. Customers cannot book online themselves; you write down what you agree on the phone or at the counter.',
    'new' => 'New booking',
    'nav' => ['day' => 'The day', 'screen' => 'Waiting room screen', 'print' => 'Print', 'report' => 'Report', 'services' => 'Services and staff'],
    'weekdays' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    'states' => ['planned' => 'Expected', 'waiting' => 'Waiting', 'active' => 'In progress', 'completed' => 'Done', 'no_show' => 'Did not come', 'cancelled' => 'Cancelled'],
    'late' => 'Running late',
    'kinds' => ['booking' => 'Booking', 'walk_in' => 'Walked in'],
    'serial' => 'Number',
    'serial_name' => 'Number :n',
    'anybody' => 'Anybody',
    'nobody' => 'No staff written',
    'minutes_all' => 'Time in all: :time',
    'back_to_day' => 'Back to the day',

    'day' => ['before' => 'Day before', 'after' => 'Day after', 'today' => 'Today', 'go' => 'Show', 'pick' => 'Day', 'closed' => 'The salon is closed on this day.', 'empty' => 'No booking and no number on this day yet.', 'grid' => 'Who is busy when', 'off' => 'Not here today', 'off_day' => 'Not here that day'],
    'groups' => ['active' => 'In progress now', 'waiting' => 'Waiting', 'planned' => 'Expected', 'done' => 'Done', 'off' => 'Did not come or cancelled'],
    'wait' => ['soon' => 'in a moment', 'about' => 'about :time', 'turn' => 'Turn: :wait (:time)', 'over' => 'falls after working hours', 'unknown' => 'No telling when the turn comes'],
    'began' => 'Began :time, may end :end',

    'setup' => ['services' => 'First write your services and how many minutes each takes; then you can take bookings.', 'staff' => 'Nobody is written as staff yet. If you work alone, write your own name.', 'go' => 'Write services and staff'],

    'walk_in' => ['title' => 'Give a number', 'help' => 'For somebody who came without a time: the next number of today. Name and mobile can stay empty.', 'button' => 'Give a number', 'more' => 'Name, mobile or more services'],
    'form' => [
        'what' => 'What, and with whom', 'more_lines' => 'Add more services', 'look' => 'Show free times', 'look_again' => 'Press again after changing the service, the staff or the day', 'when' => 'When', 'who' => 'Who is coming', 'free' => 'Free times on :day',
        'none_free' => 'There is not enough free time in one go for this on that day. Try another day or somebody else, or type a time below.', 'not_open' => 'The salon is closed on this day, or nobody works. Try another day.', 'pick_first' => 'First pick the service and the day, then press "Show free times".',
        'other_time' => 'Type another time', 'other_time_help' => 'For example 06:30. It counts instead of the choice above.', 'mobile_help' => 'If a customer with this number is there already, that name is used.',
        'repeat' => 'The same time every few weeks', 'repeat_help' => 'For example every 4 weeks, up to 6 times in all. A day on which the time is not free is left out, and you are told.', 'save' => 'Write the booking', 'change' => 'Save the change', 'change_title' => 'Change the booking', 'customer' => 'Customer: :name', 'other_customer' => 'Another customer',
        'morning' => 'Morning', 'noon' => 'Afternoon', 'evening' => 'Evening',
    ],
    'fields' => [
        'day' => 'Day', 'time' => 'Time', 'other_time' => 'Time', 'lines' => 'Service', 'service' => 'Service', 'staff' => 'With', 'outside' => 'Keep it even outside working hours', 'same_person' => 'Yes, this is the same person', 'party_id' => 'Customer', 'name' => 'Name', 'mobile' => 'Mobile number', 'note' => 'Note',
        'weeks' => 'Every how many weeks', 'times' => 'Times in all', 'by' => 'Who cancelled', 'why' => 'Reason',
    ],
    'steps' => ['came' => 'Has come', 'start' => 'Begin', 'done' => 'Done', 'no_show' => 'Did not come', 'cancel' => 'Cancel', 'back' => 'Wrong press, one step back', 'no_bill' => 'No bill needed', 'bill_after_all' => 'A bill is needed', 'bill' => 'Make the bill', 'change' => 'Change time, services or staff', 'again' => 'Book again'],
    'cancel_ask' => 'Who cancelled?',
    'cancelled_by' => ['customer' => 'The customer', 'salon' => 'The salon', 'mistake' => 'Written by mistake'],
    'with' => 'Who does the work',

    'show' => ['times' => 'Times', 'booked' => 'Agreed for', 'came' => 'Came', 'began' => 'Began', 'done' => 'Done', 'price' => 'Price', 'no_price' => 'No price written', 'total' => 'Total at list price', 'price_help' => 'The price when this was written. The bill has the last word.', 'by' => 'Written by :name', 'more' => 'Other bookings made together', 'customer' => 'Account of the customer', 'billed' => 'Billed', 'no_bill' => 'No bill needed: :why', 'open_bill' => 'Show the bill', 'no_bill_why' => 'Why none is needed', 'no_bill_example' => 'For example putting earlier work right'],
    'unbilled' => ['title' => 'Done, not billed', 'help' => 'Work of the last :days days that has no bill yet.'],
    'clashes' => ['title' => 'Bookings on days off', 'short' => 'Bookings at a time when that person does not work: :count.', 'look' => 'Show and change', 'help' => 'Because of a day off, other hours or somebody who left, these bookings no longer fit. Tell the customer and change the time or the person.', 'none' => 'All bookings fit.', 'who' => ':names does not work then'],
    'screen' => ['title' => 'Waiting room screen', 'now' => 'Now', 'next' => 'Next', 'nobody' => 'Nobody is waiting now', 'more' => ':count more', 'names_on' => 'Show names', 'names_off' => 'Hide names', 'about' => 'Times are estimates', 'full' => 'Leave this page open on a TV or tablet; it renews itself.'],
    'print' => ['title' => 'List of the day', 'button' => 'Print', 'printed' => 'Printed :day', 'everybody' => 'Everybody', 'mobiles_on' => 'With mobiles', 'mobiles_off' => 'Without mobiles', 'time' => 'Time', 'customer' => 'Customer', 'work' => 'Work', 'state' => 'State', 'note' => 'Note', 'empty' => 'Nothing is written for this day.'],
    'by_word' => 'By',
    'by' => ['hour' => 'Hour', 'weekday' => 'Weekday', 'staff' => 'Staff', 'service' => 'Service'],
    'cols' => ['visits' => 'All', 'booked' => 'Booked', 'walk_in' => 'Walked in', 'done' => 'Done', 'no_show' => 'Did not come', 'share' => 'Share not come', 'cancelled' => 'Cancelled'],
    'report_help' => 'Hour and weekday are those the customer wanted to come at. Entries made by mistake are left out. Somebody with several services counts once with each staff member or service, so these can add up to more than the total.',

    'done' => [
        'booked' => 'Booked: :day, :time. Times in all: :count.', 'before' => 'This booking was written already.', 'left_out' => 'The time was not free on these days, so nothing was written: :days', 'walk_in' => 'Number :n. Turn: :wait.', 'after_hours' => 'There is no room within working hours, so it falls later.',
        'changed' => 'The change is saved.', 'came' => ':name has come, number :n.', 'start' => 'Work for :name has begun.', 'done' => 'Work for :name is done.', 'no_show' => 'Written: :name did not come.', 'cancel' => 'Cancelled.', 'back' => 'One step back, now: :state.', 'no_bill' => 'Written: no bill is needed.', 'bill_after_all' => 'Back on the list for a bill.',
        'also' => 'Please look: :staff also has :name in progress. If that is over, press "Done" there.',
    ],
    'errors' => [
        'form' => 'The form is too old. Open the page again and write it once more.', 'changed' => 'Somebody else changed this meanwhile. Please look again.', 'state' => 'The state is ":state" now, so this cannot be done.', 'not_today' => 'This booking is for :day, not for today.', 'too_early' => 'The time is :time and has not come yet.',
        'cancelled_by' => 'Pick who cancelled.', 'billed' => 'This has a bill already.', 'not_to_bill' => 'This cannot be billed, its state is: :state.',
        'no_service' => 'Pick what is to be done.', 'too_many' => 'At most :most services at a time.', 'service' => 'This service is no longer on the list. Pick another one.', 'staff' => 'This person is not on the staff list now. Pick somebody else.', 'cannot' => ':staff does not do ":service". Pick somebody else.',
        'no_time' => 'Pick or type a time.', 'time' => 'Write the time like this: 14:30.', 'time_over' => ':time today is over. For a time after noon use the 24-hour clock, for example 15:00 for 3 PM.', 'past' => 'That day is over. Pick today or a later day.', 'far' => 'Bookings are not taken that early. At most :days days ahead.',
        'nobody_does' => 'Nobody on the list does ":service". Set it on the staff page first.', 'not_working' => ':staff does not work at :time, or the hours end before the work does. :near To keep it anyway, tick "Keep it even outside working hours".', 'not_working_all' => ':time is outside working hours, or the hours end before the work does. :near To keep it anyway, tick "Keep it even outside working hours".',
        'taken' => ':staff is busy at :time. :near', 'taken_all' => 'Nobody is free at :time. :near', 'chairs' => 'All chairs are taken at :time. :near', 'near' => 'Free times near it: :times.', 'near_none' => 'There is no free time left on this day.', 'taken_now' => 'Somebody else just took this time. Pick another one.',
        'customer' => 'Give the mobile number of the customer.', 'name' => 'Write the name of the new customer.', 'same_person' => 'This mobile number stands under the name ":name". Tick if it is the same person, or check the number.',
    ],
    'news' => ['title' => 'Appointments today', 'own' => 'Booked with you today: :count, the first at :time.', 'all' => 'Booked today: :count, the first at :time.'],
    'audit' => ['booking' => 'Booking written: :code, :day :time', 'walk_in' => 'Number given: :code, :day :time', 'changed' => 'Appointment changed: :code', 'no_bill' => 'Written that no bill is needed: :code', 'bill_after_all' => 'Written that a bill is needed: :code', 'party' => 'New customer from an appointment: :name'],
];
