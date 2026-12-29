<?php

/** M77.02 Income of the day of a diagnostic centre. Added by hand (batch 45). */
return [
    'columns' => ['day' => 'Day', 'bills' => 'Bills', 'tests' => 'Tests', 'gross' => 'Price of the tests', 'less' => 'Discount', 'owed' => 'Still owed', 'same' => 'Taken for bills of that day', 'older' => 'Taken for older bills', 'back' => 'Given back', 'taken' => 'Money that came in', 'income' => 'Other income', 'reagents' => 'Reagents and kits', 'referrers' => 'Money of referring doctors', 'pay' => 'Pay', 'costs' => 'Other costs', 'left' => 'Left after costs'],
    'of_bills' => 'Bills of this time', 'net' => 'Bills in all', 'money' => 'Money that came in', 'moved' => 'By entries taken back', 'places' => 'Where the money is', 'spent' => 'Costs', 'none' => 'No cost was written.', 'by_test' => 'Which test how often', 'n' => 'Times: :n', 'days' => 'Day by day', 'nothing' => 'Nothing was written in this time.',
    'write_cost' => 'Write a cost', 'cost' => ['rent' => 'Rent', 'power' => 'Electricity', 'tea' => 'Tea and snacks', 'other' => 'Other'],
    'count' => 'Count the cash at the end of the day',
    'help' => 'What is left is the income of this time without all costs that are written. Costs taken on credit and pay that is written are taken off too, given or not. Reagents count on the day they are used. No name of a patient and no number of a bill stands here.', 'not_all' => 'You may not see pay or the money of doctors, so what is left is not shown.',
    'card' => ['bills' => 'Bills today', 'waiting' => 'Bills with papers not ready', 'taken' => 'Money that came in today', 'owed' => 'Owed in all'],
    'home' => ['new' => 'New bill', 'take' => 'Take money', 'ready' => 'Papers ready', 'day' => 'Income of the day'],
];
