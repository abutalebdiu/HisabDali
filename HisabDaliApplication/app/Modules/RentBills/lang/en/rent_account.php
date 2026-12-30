<?php

// M55.03 The account of one tenant. Added by hand (batch 34).
return [
    'title' => 'Account of the tenant',
    'owes' => 'owes :sum',
    'ahead' => ':sum ahead',
    'clear' => 'nothing owed',
    'open' => 'Bills that are open',
    'moves' => 'Every entry, the last one first',
    'none' => 'Nothing is written yet.',
    'after' => 'After it: :state',
    'of' => 'of :sum',
    'columns' => ['date' => 'Date', 'what' => 'What', 'number' => 'Number', 'bill' => 'Bill', 'paid' => 'Paid or set off', 'after' => 'After it'],
    'types' => ['rent_bill' => 'Bill', 'rent_take' => 'Money taken', 'rent_set_off' => 'Taken from the advance', 'rent_let_off' => 'Let off', 'rent_start' => 'Owed from before HisabDali', 'rent_move' => 'Account moved with the unit', 'rent_advance' => 'Advance', 'rent_advance_back' => 'Advance given back', 'rent_general' => 'Money of a general page set against the bills', 'other' => 'Another entry'],
    'audit' => ['exported' => 'Account of a tenant exported to Excel', 'printed' => 'Account of a tenant printed'],
];
