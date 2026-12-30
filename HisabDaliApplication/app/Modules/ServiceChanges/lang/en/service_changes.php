<?php

/* M81.08 Cancelling a booking of a service and changing its time. Added by hand (batch 23). */
return [
    'fields' => ['time' => 'New day and time', 'day' => 'New date', 'slot' => 'New time', 'why' => 'Reason'],
    'changed' => 'How the time changed',
    'from_to' => 'From :old to :new',

    'promise' => [
        'free' => 'Cancelling costs nothing until the work begins.',
        'fee' => 'Cancelling is free until the provider confirms. After that it is free until :hours hours before the time of the work, then it costs :amount.',
    ],

    'cancel' => [
        'free' => 'Cancelling now costs nothing.',
        'free_unconfirmed' => 'The provider has not confirmed yet, so cancelling costs nothing.',
        'free_moved' => ':provider asked to change the time, so cancelling costs nothing.',
        'free_late' => ':provider did not come in time, so cancelling costs nothing.',
        'free_until' => 'Cancelling is free until :until. After that it costs :amount, which goes to :provider.',
        'costs' => 'If you cancel now you pay :amount. It was free until :until. The money goes to :provider.',
        'sure_costs' => 'Cancel and pay :amount',
        'final' => 'It cannot be undone; you would have to book again.',
        'was_free' => 'Cancelling this one costs nothing.',
    ],

    'owed' => ':amount is still owed for cancelling booking :number late. You can book a new service once :provider has the money or lets it off.',
    'owed_link' => 'See the bill',

    'buyer' => [
        'title' => 'Change the time',
        'note_open' => ':provider has not confirmed yet, so the time changes at once and their time to answer begins anew. The price stays the same.',
        'note_confirmed' => 'The time changes only when :provider agrees. Until then the old time stands. The price stays the same.',
        'left' => 'You can change it :count more times, until :hours hours before the work.',
        'none' => ':provider has no other free time in the coming days.',
        'button_open' => 'Change the time',
        'button_confirmed' => 'Ask for this time',
        'waits' => 'You asked for another time: :new',
        'waits_note' => ':provider has until :until to answer. Without an answer the old time stays: :old.',
        'take_back' => 'Take the question back',
        'offer' => ':provider asks for another time',
        'offer_note' => 'The old time: :old. Without your answer by :until it stays. The price is the same. You can also cancel the booking now at no cost.',
        'yes' => 'Yes, come at this time',
        'no' => 'No, keep the old time',
    ],

    'panel' => [
        'title' => 'Ask for another time',
        'note' => 'The time changes only when the buyer agrees. Until then the old time stands. When you move the time, the buyer may cancel at no cost.',
        'button' => 'Ask the buyer',
        'asked' => 'The buyer asks for another time',
        'asked_note' => 'The old time: :old. Answer by :until. Without an answer the old time stays.',
        'offered' => 'You asked for another time',
        'offered_note' => 'The buyer has until :until to answer. Without an answer the old time stays: :old.',
        'yes' => 'Yes, I will come then',
        'no' => 'No, keep the old time',
        'take_back' => 'Take the question back',
        'by_buyer' => 'Asked by the buyer',
        'by_provider' => 'Asked by you',
    ],

    'done' => [
        'moved' => 'The time is changed. The provider has been told.',
        'asked' => 'The provider has been told. The time changes when they agree.',
        'agree' => 'The new time is set.',
        'refuse' => 'The old time stays.',
        'take_back' => 'The question is taken back; the old time stays.',
        'offered' => 'The buyer has been told. The time changes when they agree.',
        'panel_agree' => 'The new time is set, and the buyer has been told.',
        'panel_refuse' => 'The old time stays, and the buyer has been told.',
        'panel_take_back' => 'The question is taken back; the old time stays.',
    ],

    'errors' => [
        'begun' => 'The work has begun, so it cannot be cancelled any more. If something is wrong, tell the provider or us.',
        'costs_now' => 'Not cancelled. Cancelling now costs :amount. If that is all right, press cancel again.',
        'owes' => ':amount is still owed for cancelling booking :number late. Once that is settled you can book again.',
        'state' => 'The time cannot be changed any more.',
        'off' => 'The time of this booking cannot be changed. If you need to, cancel it and book again.',
        'often' => 'The time of this booking has been changed :count times and cannot be changed again.',
        'soon' => 'The time can be changed until :hours hours before the work, and that has passed. Call the provider and talk about it.',
        'waits' => 'A question for another time is still waiting for its answer.',
        'many_asks' => 'Another time has been asked for too often for this booking. Call the provider and talk about it.',
        'taken' => 'That time is no longer free. Pick another one.',
        'said_no' => 'They have already said no to that time. Pick another one.',
        'same' => 'The booking is already at this time. Pick another one.',
        'too_soon' => 'Give a time at least one hour from now.',
        'full' => 'There is no room at that time; other work is there.',
        'not_active' => 'The service page is not live now, so no new time can be taken. The old time stands.',
        'late' => 'The time to answer is over; the old time stays.',
        'over' => 'This question is no longer open. Look at the time of the booking.',
        'not_yours' => 'This question is not yours to answer.',
        'new_time' => 'The buyer has changed the time meanwhile. It is now: :when. Look at it and confirm again.',
    ],

    'notice' => [
        'buyer' => [
            'offer' => ['title' => 'The provider asks for another time', 'body' => ':service: :new. Say by :until whether that is fine. (:number)'],
            'yes' => ['title' => 'The new time is set', 'body' => ':provider comes :new. :service (:number)'],
            'no' => ['title' => 'The old time stays', 'body' => ':provider cannot come at the new time. The time: :old. (:number)'],
            'late' => ['title' => 'The old time stays', 'body' => 'There was no answer about the new time. The time: :old. (:number)'],
            'taken_back' => ['title' => 'The old time stays', 'body' => ':provider took back the question for another time. The time: :old. (:number)'],
        ],
        'provider' => [
            'moved' => ['title' => 'The buyer changed the time of a booking', 'body' => ':service, new time: :new. Confirm or decline by :answer. (:number)'],
            'asked' => ['title' => 'The buyer asks for another time', 'body' => ':service: :new. Answer by :until. (:number)'],
            'offer_yes' => ['title' => 'The buyer agrees to the new time', 'body' => ':service, :new. (:number)'],
            'offer_no' => ['title' => 'The old time stays', 'body' => 'The buyer does not agree to the new time. The time: :old. (:number)'],
            'late' => ['title' => 'The old time stays', 'body' => 'The buyer did not answer about the new time. The time: :old. (:number)'],
            'taken_back' => ['title' => 'The old time stays', 'body' => 'The buyer took back the question for another time. The time: :old. (:number)'],
        ],
    ],

    'sms' => [
        'offer' => 'HisabDali: :provider asks for another time for your booking :number: :new. Say on the website whether that is fine.',
        'yes' => 'HisabDali: the new time of booking :number is :new.',
    ],

    'audit' => [
        'charged' => 'Charge for a late cancel: :number, :amount',
        'asked' => 'Asked the buyer for another time: :number, :new',
        'agreed' => 'Agreed to the new time of the buyer: :number, :new',
        'refused' => 'Said no to the new time of the buyer: :number, :new',
        'taken_back' => 'Took back the question for another time: :number, :new',
    ],
];
