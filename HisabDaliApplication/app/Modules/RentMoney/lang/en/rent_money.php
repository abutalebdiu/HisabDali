<?php

// M55 The entries with a tenant (RentMoney). Added by hand (batch 34).
return [
    'errors' => [
        'tenant_missing' => 'Both the tenant and the unit are needed.',
        'same_unit' => 'That is the same unit. Pick another one.',
        'nothing' => 'There is no sum to record.',
        'sum' => 'The sum has to be above zero.',
        'too_much' => 'At most :sum can be recorded at once.',
        'day_later' => 'The day cannot be after today.',
        'more_than_held' => 'The advance held for this tenant is :sum. No more can be given back or used.',
        'more_than_owed' => 'This tenant owes :sum. No more can be taken off.',
        'more_than_ahead' => 'This tenant has paid :sum ahead. More than that cannot be given back.',
        'advance_used' => 'Part of the earlier advance was given back or used for rent. Keep at least :sum.',
        'more_than_general' => 'Money of this tenant on the general pages: :sum. No more than that can be set against a bill.', 'general_used_undo' => 'This money was set against rent bills later. Take that back first, on the account of the tenant.',
        'advance_used_undo' => 'This advance was given back or used for rent later. Undo that entry first.',
        'not_ours' => 'This is not an entry with a tenant.',
    ],
    'reasons' => ['start' => 'Earlier account put right'],
];
