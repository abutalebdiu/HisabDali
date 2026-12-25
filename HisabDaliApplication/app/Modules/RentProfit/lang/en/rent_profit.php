<?php

// M55.06 Profit and loss by house. Added by hand (batch 34).

return [
    'title' => 'Profit and loss by house',
    'no_house' => 'No house is written yet. First write a house and its tenants.',
    'other_times' => 'Earlier months and years',
    'year' => 'Year :year',
    'fiscal' => 'July to June :year',
    'all' => 'All together',
    'got' => 'Rent and bills',
    'cost' => 'Costs',
    'left' => 'Left',
    'less' => 'Short by',
    'heads' => 'What the costs were',
    'units' => 'By flat and unit',
    'whole' => 'The whole house',
    'cols' => ['name' => 'House and unit', 'rent' => 'Rent', 'bills' => 'Bills', 'income' => 'Other income', 'repairs' => 'Repairs', 'other' => 'Other costs', 'tax' => 'Holding tax and land tax', 'let_off' => 'Let off', 'left' => 'Left', 'in_hand' => 'Received', 'owed' => 'Owed by tenants', 'advance' => 'Advance held', 'days' => 'Empty days'],
    'in_hand' => 'You received :sum from tenants in this time.',
    'owed' => 'Tenants still owe :sum; it has not come in yet.',
    'ahead' => ':sum is paid ahead.',
    'advance' => 'You hold advances of :sum. That is not income, it has to be given back.',
    'empty' => 'Empty for :n days',
    'lost' => 'At the rent you ask, that is about :sum less.',
    'none' => ['title' => 'No house is named', 'help' => 'Nobody wrote which house these belong to, so they are not shared out among the houses. Choose the house when you write them and they stand in the right place.', 'got' => 'Income :sum', 'cost' => 'Costs :sum'],
    'how' => ['title' => 'How it is counted', 'count' => 'Rent counts as income when the bill is made, whether the money has come or not. What was received is shown beside it.', 'empty' => 'Empty days are counted from the day the unit was written in HisabDali, or from the first tenant if that was earlier.'],
];
