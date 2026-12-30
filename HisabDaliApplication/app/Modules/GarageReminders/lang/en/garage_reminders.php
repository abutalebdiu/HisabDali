<?php

// M84.05 The next service of customers' vehicles. Added by hand (batch 47).
return [
    'title' => 'Next services',
    'intro' => 'Which vehicle needs which work again, and when. Tell the customer when the time comes.',
    'new' => 'Write a next service', 'or' => 'or', 'at_km' => 'when the meter says :km km',
    'nav' => ['days' => 'Next services', 'warranties' => 'Warranties', 'back' => 'Work that came back', 'terms' => 'Usual warranties', 'sms' => 'SMS'],
    'tabs' => ['week' => 'Within 7 days', 'month' => 'Within 30 days', 'over' => 'Passed', 'km' => 'By km', 'closed' => 'Done or left out'],
    'none' => ['week' => 'No vehicle needs a service in the next 7 days.', 'month' => 'No vehicle needs a service in the next 30 days.', 'over' => 'No service has passed its time.', 'km' => 'No service is written by km.', 'closed' => 'Nothing is done yet.'],
    'fields' => ['work' => 'For which work', 'days' => 'After how many days', 'on' => 'Or on which day', 'km' => 'After how many more km', 'at_km' => 'When the meter says (km)', 'vehicle' => 'Vehicle'],
    'hints' => ['work' => 'For example: engine oil, brakes', 'when' => 'Write days, a day or km, whichever you know. With both, the one that comes first counts.', 'no_meter' => 'The meter of this vehicle was not written down yet, so km cannot be counted here.'],
    'guess' => 'A guess: around :day', 'guess_help' => 'Worked out from the km the vehicle drove on a usual day so far. The real day may be earlier or later.',
    'no_day' => 'No day can be named. Once the meter was written down twice, at least 14 days apart, a guess can be shown.',
    'last_km' => 'Meter last seen at :km km (:day)', 'left_km' => ':km km left', 'reached' => 'The km are reached', 'no_reading' => 'No meter reading',
    'today' => 'Today', 'told' => ['told' => 'Told', 'sent' => 'SMS sent', 'sending' => 'SMS on its way', 'failed' => 'The SMS did not go, please call'],
    'list' => ['call' => 'Call', 'done' => 'The service is done', 'drop' => 'Leave out', 'reopen' => 'Back to the list', 'tell' => 'Tell the customer', 'open' => 'Open', 'edit' => 'Change the day or km', 'more' => 'More'],
    'states' => ['open' => 'Waiting', 'done' => 'Done', 'dropped' => 'Left out'],
    'closed_on' => 'Done on :day', 'away' => 'The vehicle is marked as coming no more, so this is not in the list.',
    'pick' => ['title' => 'Which vehicle', 'search' => 'Number, name of the vehicle or of the customer', 'go' => 'Search', 'none' => 'No such vehicle was found.', 'add' => 'Add a new vehicle'],
    'bill' => ['title' => 'Next service', 'help' => 'Write when it should come again and you will be reminded in time. Leave it empty when it is not needed.', 'more' => 'For one more piece of work', 'done_title' => 'Written down before', 'done_help' => 'Tick what was done with this job.'],
    'vehicle' => ['title' => 'Next service', 'none' => 'No next service is written for this vehicle.'],
    'schedule' => 'Service of a vehicle: :work',
    'news' => ['title' => 'Services due today', 'today' => 'Services due today: :n.', 'over' => 'Passed already: :n.'],
    'done' => ['created' => 'The next service is written.', 'updated' => 'Changed.', 'done' => 'Written down as done.', 'dropped' => 'Left out of the list.', 'reopened' => 'Back in the list.'],
    'errors' => [
        'work' => 'Write for which work.', 'when' => 'Write after how many days, on which day or after how many km, one of them at least.', 'no_meter' => 'No meter reading of this vehicle is written. Write days instead of km.', 'km_past' => 'The meter says :km km already. Write more than that.', 'past' => 'Choose a day after today.', 'not_open' => 'This cannot be changed any more.',
        'vehicle' => 'The vehicle was not found.', 'sms_gone' => 'This is not in the list any more.', 'sms_no_mobile' => 'This customer has no mobile number.', 'sms_archived' => 'This customer is archived.', 'sms_opted_out' => 'This customer does not want SMS.', 'sms_not_agreed' => 'First ask whether the customer agrees to SMS.', 'sms_told' => 'This customer was told already.',
        'sms_hour' => 'SMS go between 9 AM and 8 PM.', 'sms_empty' => 'You have no SMS left.', 'sms_limit' => 'The limit of SMS for today or this month is reached.', 'sms_no_limits' => 'First write on the SMS page how many may go in a day and in a month.', 'sms_failed' => 'The SMS did not go. Please call.',
    ],
    'audit' => ['created' => ':name: next service written (:work)', 'updated' => ':name: next service changed (:work)', 'done' => ':name: service done (:work)', 'dropped' => ':name: next service left out (:work)', 'reopened' => ':name: next service back in the list (:work)'],
];
