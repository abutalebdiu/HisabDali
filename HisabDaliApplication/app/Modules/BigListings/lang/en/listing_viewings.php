<?php

// M15.14 Coming to see a vehicle or machine. English. Added by hand (batch 17).

return [
    'mine' => 'My visits',
    'mine_intro' => 'Which vehicle or machine you go to see, and when.',
    'mine_empty' => 'You have not asked for any visit yet.',
    'title' => 'Who comes to see',
    'intro' => 'Buyers asked for a time to come and see your vehicle or machine. Agree, give another time or say no. You can call them first.',
    'empty' => 'Nobody here.',
    'tabs' => ['new' => 'To answer', 'waiting' => 'Waiting for the buyer', 'agreed' => 'Coming', 'over' => 'Over'],
    'one' => 'Visit',
    'fields' => ['day' => 'Day', 'time' => 'Time', 'name' => 'Your name', 'mobile' => 'Mobile number', 'note' => 'Anything to say', 'answer' => 'Your words', 'step' => 'Step'],
    'note_help' => 'For example: I will bring a mechanic.',
    'answer_help' => 'The buyer reads it.',
    'pick_day' => 'Choose a day',
    'pick_time' => 'Choose a time',
    'state' => [
        'asked' => 'Waiting for the seller', 'offered' => 'Another time was given', 'agreed' => 'Agreed', 'refused' => 'The seller did not agree', 'withdrawn' => 'Taken back by the buyer',
        'called_off' => 'Called off by the seller', 'no_answer' => 'No answer in time', 'done' => 'Seen', 'missed' => 'The buyer did not come',
    ],
    'steps' => ['accept' => 'Agree', 'offer' => 'Give another time', 'refuse' => 'Say no', 'call_off' => 'Call it off', 'done' => 'Came and saw it', 'missed' => 'Did not come'],
    'buyer_steps' => ['accept' => 'I come at this time', 'again' => 'Ask for another time', 'withdraw' => 'I do not come'],
    'wanted' => 'Asked for: :time',
    'offered' => 'Time from the seller: :time',
    'agreed_at' => 'Agreed: :time',
    'said' => 'The seller wrote',
    'wrote' => 'The buyer wrote',
    'place' => 'Where',
    'seller' => 'Seller',
    'keep_link' => 'Keep the address of this page or bookmark it. You asked without signing in, so you see the seller\'s answer only here.',
    'gone' => 'It is not in the shop any more.',
    'closed' => ['sold' => 'It is sold.'],
    'done' => [
        'asked' => 'The seller was told. When they agree or give another time you see it here.',
        'accept' => 'The time is agreed.', 'offer' => 'The other time was sent.', 'refuse' => 'The buyer was told.', 'call_off' => 'Called off. The buyer hears it.', 'done' => 'Written down.', 'missed' => 'Written down.',
        'again' => 'The new time was sent to the seller.', 'withdraw' => 'Taken back. The seller hears it.',
    ],
];
