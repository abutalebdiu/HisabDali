<?php

/** Advances of buyers (M59.04). Added by hand (batch 36). */
return [
    'title' => 'Advances of buyers', 'singular' => 'Booking', 'new' => 'Booking money taken', 'change' => 'Change the booking', 'more' => 'More booking money', 'sell' => 'Write the sale', 'call_off' => 'Call the booking off', 'settle' => 'Settle the money',
    'none' => 'No bookings. When somebody pays ahead to keep an animal, write it here.', 'none_done' => 'No finished bookings.', 'show_done' => 'Show finished bookings', 'show_open' => 'Show standing bookings',
    'to_settle' => 'Money of these is still to be settled', 'n_open' => 'Standing bookings', 'held' => 'Money of buyers you hold', 'no_animal' => 'No animal chosen yet', 'no_day' => 'No day yet', 'takes_on' => 'takes it on :day', 'of_price' => 'price :sum', 'booked_by' => 'Booked by :who', 'is_booked' => 'This animal is booked.',
    'states' => ['open' => 'Standing', 'used' => 'Sold', 'called_off' => 'Called off'],
    'why' => ['gone' => 'The animal is not on the farm any more, but the booking stands.', 'off' => 'The money is not given back or settled yet.'],
    'ask' => ['gone' => 'The animal is not on the farm any more and this buyer did not get it. Write below what happens with the :sum.', 'off' => 'You still hold :sum of the buyer. Write below when you give it back or keep it.'],
    'kinds' => ['taken' => 'Booking money taken', 'back' => 'Given back', 'kept' => 'Not given back, kept', 'used' => 'Taken off the price of the sale'],
    'sums' => ['left' => 'Booking money held', 'to_pay' => 'The buyer still pays'],
    'rests' => ['later' => 'The rest I give later', 'keep' => 'The rest I keep (it becomes income)'],
    'fields' => [
        'party_id' => 'Or choose somebody you know', 'party_name' => 'Name of the buyer (if new)', 'party_only' => 'Buyer', 'unit_id' => 'Which animal', 'agreed' => 'Price agreed', 'take_on' => 'Takes it on', 'note' => 'Note', 'amount' => 'How much came', 'taken_on' => 'Came on', 'payment_account_id' => 'Money into',
        'back' => 'Given back', 'done_on' => 'Day', 'back_account' => 'Money out of', 'rest' => 'If something is left', 'reason' => 'Why it is called off', 'form_key' => 'Form',
    ],
    'help' => ['unit' => 'Leave it empty when no animal is chosen yet.', 'not_income' => 'Booking money is not your income yet, it is the buyer\'s money. At the sale it is taken off the price by itself.', 'back' => ':sum is held'],
    'done' => ['taken' => 'The booking is written.', 'changed' => 'Changed.', 'more' => 'The money is written.', 'settled' => 'Written.'],
    'papers' => ['title' => 'Papers of the money', 'taken' => 'Booking money for: :animal', 'back' => 'Booking money given back to :name', 'kept' => 'Booking money of :name was not given back', 'kept_line' => 'Booking money kept'],
    'notice' => ['title' => 'Booked animals are taken tomorrow', 'body' => ':n booked animals or agreed days are for tomorrow. See the list.'],
    'errors' => [
        'party' => 'Choose whose advance it is',
        'total' => 'The sum given back must be the same on both sides',
        'animal' => 'Choose the animal', 'gone' => ':name is not on the farm any more', 'booked' => ':name is booked by :who already', 'amount' => 'Write how much came', 'account' => 'Choose the account of the money', 'over_price' => 'The booking money would be more than the price agreed, :price',
        'not_open' => 'This booking is over', 'nothing_left' => 'No money of this booking is held', 'back_over' => ':left is held. More cannot be given back.', 'used_already' => 'This booking money was used by a sale or given back. Take that sale or return back first.',
    ],
    'audit' => ['created' => ':name booked: :animal', 'updated' => 'Booking of :name changed', 'called_off' => 'Booking of :name called off'],
];
