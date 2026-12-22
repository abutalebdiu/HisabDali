<?php

// M24.09 All deliveries at a glance, in English. Added by hand (batch 17).

return [
    'title' => 'All deliveries at a glance',
    'intro' => 'How the goods of all sellers travel, how many arrived, how many came back and what is stuck. Nothing is changed from here.',
    'tabs' => ['index' => 'Every way', 'couriers' => 'Couriers', 'agents' => 'Delivery agents'],
    'from' => 'Goods that left from', 'to' => 'until', 'district' => 'Buyer\'s district', 'all_districts' => 'All districts', 'by_district' => 'By district',
    'empty' => 'No goods left in these days.',
    'csv' => 'Download CSV', 'off' => 'off', 'late' => 'Late',
    'now_note' => '"On the way", "stuck" and the money are as of now, the rest is of the days chosen.',
    'elsewhere' => 'Couriers whose name was typed by hand have :amount more.',
    'bad_keys' => ':count with wrong keys',
    'stuck' => 'Stuck parcels', 'none_stuck' => 'No parcel is stuck.',
    'search' => 'Order, tracking number or seller', 'search_agent' => 'Name, number or mobile', 'only_late' => 'Only those who are late', 'no_agents' => 'No agent was found.', 'limit' => 'limit :amount',
    'columns' => [
        'way' => 'Way', 'courier' => 'Courier', 'sent' => 'Left', 'delivered' => 'Arrived', 'back' => 'Came back', 'back_percent' => 'Share back', 'hours' => 'Hours on average', 'away' => 'On the way', 'late' => 'Past its time',
        'silent' => 'Stuck', 'accounts' => 'Sellers\' accounts', 'held' => 'Has money', 'agent' => 'Agent', 'area' => 'Area', 'state' => 'State', 'open_jobs' => 'Jobs in hand',
    ],
    'agents' => ['waiting' => 'Waiting for approval', 'active' => 'Working', 'paused' => 'Paused', 'stopped' => 'Stopped'],
    'jobs' => ['offered' => 'Nobody took it yet', 'taken' => 'Taken, not fetched', 'with_agent' => 'Goods with the agent', 'not_given' => 'Could not be given', 'late' => 'Past its time', 'delivered' => 'Arrived, 30 days', 'returned' => 'Came back, 30 days'],
    'cash' => ['held' => 'Cash with agents', 'over' => ':over over their limit, :late late'],
];
