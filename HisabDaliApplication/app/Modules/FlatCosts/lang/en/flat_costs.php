<?php

// M50.03, M50.04 Costs of a building and money asked from the flats (batch 31).
return [
    'title' => 'Costs of the building',
    'intro' => 'Press the button of the cost, write the sum and save.',
    'nav' => ['index' => 'Costs of the month', 'works' => 'Big repairs', 'ask' => 'Money from the flats', 'meters' => 'Meters of flats'],
    'write' => 'What was the cost for',
    'kinds' => ['guard' => 'Guards', 'cleaning' => 'Cleaning', 'lift' => 'Lift', 'generator' => 'Generator fuel', 'electricity' => 'Electricity', 'water' => 'Water', 'repair' => 'Repair', 'other' => 'Other cost'],
    'before' => 'Month before', 'after' => 'Next month', 'total' => 'All costs', 'last' => ':sum the month before', 'this_month' => 'This month', 'month_before' => 'Month before',
    'by_heads' => 'By heading', 'by_funds' => 'By fund', 'list' => 'Costs written', 'none' => 'No cost was written in this month.',
    'undo' => 'Take it back', 'taken_back' => 'taken back',
    'pay' => [
        'title' => 'Pay of guards and staff', 'help' => 'The salary part is on, so write the pay of guards and cleaners there and not here.', 'sum' => 'Pay written this month: :sum in all.', 'go' => 'Go to salaries',
        'cleaning' => 'Pay of staff is written on the salary page, not here. Here only costs such as brooms, cleaner and taking the rubbish away.',
    ],
    'share' => [
        'title' => 'What falls on each flat', 'equal' => 'Costs of the general fund :sum, shared equally by :n flats, each', 'size' => 'By size (:n square feet in all)', 'sq_ft' => ':n sq ft',
        'no_size' => 'The size of :n flats is not written, so the share by size cannot be shown.', 'help' => 'To compare with when you set the service charge. Nothing is asked from anybody here. Costs of the reserve or another fund are not in it.',
    ],
    'bills' => ['title' => 'Regular bills', 'none' => 'No regular bill has to be paid now.', 'last' => 'Last day :day', 'pay' => 'Pay', 'add' => 'Add a regular bill', 'all' => 'All regular bills'],
    'meters' => [
        'title' => 'Meters', 'short' => 'Readings of the main meter of the building and the sub-meters of the flats.', 'all' => 'All meters',
        'page' => 'Meters of flats', 'help' => 'What a sub-meter counted can be asked from its flat. Look it over and tick. A reading is asked for only once.',
        'none' => 'There is no new reading to ask for. Write the readings of the sub-meters on the page of meters first.',
        'which' => 'Whose meter is it', 'no_price' => 'No price per unit is written on this meter, so the sum cannot be worked out.', 'set_price' => 'Write the price', 'button' => 'Ask for those ticked',
        'due' => ':what, :units :unit, reading of :day',
    ],
    'ask' => [
        'title' => 'Money from the flats', 'intro' => 'Ask all flats at once for a big repair or something else. You first see what falls on each flat; it is written when you say yes.',
        'button' => 'See what falls on each', 'look' => ':n flats, :sum in all. To be paid on :day. Goes into: :fund.', 'yes' => 'Yes, write it as due', 'back' => 'Go back',
        'no_flats' => 'Write down the flats first.', 'to_flats' => 'Page of flats',
    ],
    'ways' => ['equal' => 'The same for all', 'size' => 'By size (square feet)'],
    'work' => ['title' => 'Asked from the flats for this work', 'none' => 'Nothing was asked from the flats yet.', 'flats' => ':n flats', 'came' => ':sum came in', 'note' => 'Who has paid and who owes stands on the page of service charges.', 'button' => 'Ask the flats for this work'],
    'fields' => [
        'amount' => 'How much', 'day' => 'Date', 'account_id' => 'Paid from', 'fund_id' => 'Which fund', 'heading_id' => 'Which heading', 'words' => 'What for', 'party_id' => 'Shop or workman (on wish)', 'work_id' => 'For which big repair (on wish)', 'why' => 'Why you take it back', 'kind' => 'Kind of cost',
        'title' => 'What it is for', 'total' => 'How much from all flats together', 'way' => 'How it is shared', 'ask_day' => 'To be paid on', 'ask_fund' => 'Into which fund', 'ask_work' => 'For which work (on wish)', 'leave_out' => 'Leave out some flats?', 'flat' => 'Flat', 'pick' => 'Reading',
    ],
    'help' => ['words' => 'For example: bill of November, lift service', 'title' => 'This name is printed on the bill. For example: lift repair', 'total' => 'The part of each flat is rounded up to a whole taka, so the sum may be a little more.', 'no_sizes' => 'The size of some flats is not written. Write it first to share by size.', 'fund' => 'Money for big repairs is usually kept in the reserve fund.'],
    'done' => ['written' => ':sum was written. Number :number.', 'undone' => 'The cost was taken back. Number :number.', 'asked' => '":title" was written as due for :n flats.', 'metered' => ':n readings, :sum in all, were written as due.'],
    'errors' => [
        'pay' => 'The pay of guards is written on the salary page now, not here. For the bill of an agency press "Other cost" and choose the heading "Guards and cleaning".',
        'heading' => 'The heading was not found. Choose another one.', 'party' => 'This shop or workman is not in the list.', 'work' => 'This repair was not found or was cancelled.', 'fund' => 'This fund was not found or is not in use.',
        'no_size' => 'The size of these flats is not written: :flats. Write it, or share equally.', 'nobody' => 'All flats were left out. Keep at least one.', 'too_much' => 'A flat cannot be asked for more than :sum at once.',
        'reading' => 'This reading was not found.', 'no_price' => ':meter: no price per unit is written.', 'flat' => 'Choose whose meter it is.', 'asked' => ':meter: this reading was asked for already.',
    ],
    'audit' => ['asked' => 'Asked from flats: :title, :n flats', 'meter' => 'Meter asked: flat :flat, :meter'],
];
