<?php

// M76.01 Days, hours, days off and rules of the SMS of a chamber. By hand (batch 44).

return [
    'title' => 'Hours and rules of the chamber',
    'sitting' => 'Hours of the chamber',
    'new' => 'Write a sitting',
    'change' => 'Change a sitting',
    'week' => 'On which days and when the doctor sits',
    'none' => 'No hours are written yet. Serials can be given without them.',
    'max_n' => 'At most :n', 'no_max' => 'No limit', 'minutes_n' => ':n minutes for one', 'from_day' => 'from :day', 'until_day' => 'until :day',
    'days' => 'Days off and other times', 'no_days' => 'No day off or other time ahead.', 'day_off' => 'Write a day off or another time', 'whole_day' => 'The whole day',
    'is_off' => 'Does not sit (:time)', 'is_moved' => 'Another time: :time', 'back' => 'As every week again', 'look' => 'Look at the day', 'no_sitting' => 'There is no sitting on this day. Choose another day.',
    'what' => ['off' => 'Does not sit', 'moved' => 'Sits at another time that day'],
    'stop' => 'No more sitting at this time',
    'span' => ':from to :until',
    'weekdays' => ['sat' => 'Sat', 'sun' => 'Sun', 'mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri'],
    'day_names' => ['sat' => 'Saturday', 'sun' => 'Sunday', 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday'],
    'screen' => 'Screen of the waiting room',
    'sms' => [
        'places' => 'Each chamber can also have a name of its own for SMS:', 'title' => 'SMS on serials to patients', 'help' => 'Each SMS is taken from the SMS you bought. It goes only to patients who agreed to SMS. All are off at the start.', 'shut' => 'Mobile numbers of patients cannot be kept now, so no SMS goes even when it is on.',
        'given' => 'SMS with the number when a serial is given', 'given_help' => 'Day, time and number.',
        'near' => 'SMS "your turn is near"', 'near_help' => 'To those who are not here yet, when the next one is called.',
        'before' => 'SMS on the evening before', 'before_help' => 'To patients who booked ahead. Not sent when the SMS with the number went on the same day.',
    ],
    'fields' => [
        'weekdays' => 'On which days', 'from' => 'From', 'until' => 'Until', 'max' => 'Most serials', 'minutes' => 'Minutes for one patient', 'starts_on' => 'From which day', 'ends_on' => 'Until which day', 'last' => 'Last day at this time',
        'day' => 'Day', 'sitting' => 'Which sitting', 'new_from' => 'New time: from', 'new_until' => 'Until', 'why' => 'Why, in a word or two', 'off_last' => 'Last day, if it is several days', 'what' => 'What happens',
        'sms_name' => 'Name of the chamber in an SMS', 'near' => 'How many before the turn', 'screen_seconds' => 'Seconds until the screen is refreshed',
    ],
    'help' => [
        'place' => 'Only counts for the whole day. If the doctor sits nowhere, leave "All chambers".',
        'max' => 'Empty means no limit. More can be given on purpose when it is full.', 'minutes' => 'With it an approximate time stands beside the serial. Can be left empty.',
        'change' => 'The new time counts from this day. Serials given before go along.', 'ends_on' => 'Leave it empty if you do not know.', 'last' => 'After this day the sitting is no more.',
        'why' => 'For example: holiday, away. Everybody in the chamber can see it.', 'off_last' => 'Only for "Does not sit" and "The whole day".',
        'sms_name' => 'Keep it short, for example: Karim Chamber. Do not write the kind of doctor: whoever sees the SMS would learn about the patient.',
    ],
    'done' => ['written' => 'The sitting is written down.', 'changed' => 'The sitting is changed.', 'stopped' => 'It is written down.', 'off' => 'The day off is written down.', 'moved' => 'The other time of that day is written down.', 'back' => 'That day is as every week again.', 'settings' => 'The rules are kept.'],
    'errors' => [
        'weekdays' => 'Choose at least one day.', 'times' => 'The end has to be after the beginning.', 'ends_before' => 'The last day has to be after the first.', 'no_day' => 'None of these days falls between the two dates.', 'many' => 'No more than :n sittings can be written.',
        'overlap_at' => 'The doctor sits at :place at this time already: :when. Two places at the same time cannot be written.', 'overlap' => 'There is a sitting at this time already: :when.', 'over' => 'This sitting ends before that day.', 'not_a_day' => 'There is no sitting on this day.', 'why' => 'Write why, in a word or two.', 'which' => 'Choose which sitting changes.',
        'booked' => ':n serials are given for this time. They stay, and nobody is told by itself. Tell the patients and move them to another day.', 'taken' => ':when: there are other serials at that time, so they cannot be put together.',
        'sms_name' => 'First write the name of the chamber for an SMS.',
    ],
    'audit' => ['written' => 'A sitting of the chamber was written', 'changed' => 'A sitting of the chamber was changed', 'stopped' => 'A sitting of the chamber was ended', 'off' => 'A day off of the chamber was written', 'moved' => 'Another time of the chamber was written for one day', 'back' => 'A day off or another time of the chamber was taken back', 'settings' => 'Rules of the chamber were changed (:count)'],
];
