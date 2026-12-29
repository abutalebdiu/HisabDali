<?php

/** Income and costs of a vet clinic, and its visits at farms (M78). Written by hand (batch 45). */
return [
    'columns' => ['day' => 'Date', 'clinic' => 'Visits at the clinic', 'farm' => 'Visits at farms', 'fees' => 'Fees and charges', 'goods' => 'Medicine sold', 'cost' => 'What the sold medicine had cost', 'back' => 'Sales returned', 'other' => 'Other income', 'spent' => 'Costs', 'left' => 'Left after costs', 'less' => 'Discount', 'taken' => 'Money came in'],
    'top' => ['visits' => 'Visits', 'taken' => 'Money came in', 'owed' => 'Owed on these bills', 'left' => 'Left after costs'],
    'sum' => 'At a glance',
    'less' => 'Discount given: :sum. The figures above are after it.',
    'places' => 'Where',
    'species' => 'Which animals',
    'visits' => ':n visits',
    'rest' => 'Returned, taken back and of other days',
    'none' => 'Nothing was written in this time.',
    'days' => 'Day by day',
    'write_cost' => 'Write a cost',
    'help' => 'A bill counts on the day it is written, also when it is not paid. "Money came in" holds older dues that were paid too. What medicine cost is counted when it is sold. No name of an owner stands here.',
    'no_pay' => 'Pay of staff is not in these sums, so what is left is not shown.',
    'farm' => ['title' => 'At farms today', 'week' => 'Seven days together', 'show' => 'Show', 'none' => 'There is no visit at a farm on this day.', 'km' => ':n kilometres', 'bill' => 'Bill :sum', 'owed' => 'owed :sum', 'sum' => 'Visits: :n, kilometres: :km, owed: :owed'],
    'card' => ['visits' => 'Visits today', 'taken' => 'Money that came in today', 'owed' => 'Owed by owners', 'vaccines' => 'Vaccines in seven days'],
    'home' => ['visit' => 'New visit', 'animal' => 'Add an animal', 'sell' => 'Sell medicine', 'vaccine' => 'Vaccines'],
];
