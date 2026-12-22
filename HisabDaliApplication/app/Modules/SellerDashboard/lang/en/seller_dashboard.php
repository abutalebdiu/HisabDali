<?php

// M15.07 The seller's dashboard. Added by hand (batch 15).

return [
    'title' => 'Online sales',
    'intro' => 'What to do now, how much was sold and where the money is.',
    'todo_title' => 'To do now',
    'todo' => [
        'new' => 'To answer', 'to_pack' => 'To pack', 'to_hand' => 'To send', 'to_fetch' => 'Buyer will fetch', 'late' => 'Late',
        'unpaid' => 'Not paid yet', 'returns' => 'Returns to handle', 'changes' => 'Waiting for the buyer about a change', 'complaints' => 'Complaints to answer',
    ],
    'todo_none' => 'Nothing to do now.',
    'period' => 'Time', 'from' => 'From', 'to' => 'To', 'show' => 'Show', 'csv_link' => 'Download CSV',
    'by' => ['label' => 'Split', 'day' => 'by day', 'week' => 'by week', 'month' => 'by month'],
    'cards' => ['orders' => 'Orders placed', 'sold' => 'Orders sold', 'goods' => 'Goods sold', 'average' => 'Average order'],
    'before' => 'Before (:from to :to) :value',
    'up' => ':percent% more', 'down' => ':percent% less', 'same' => 'the same',
    'chart' => 'Goods sold',
    'chart_none' => 'No sales in this time.',
    'chart_line' => ':orders orders placed, :sold sold',
    'earning' => 'Earnings',
    'earning_help' => 'By the day the buyer got the goods. What the goods cost you is in the profit and loss report.',
    'figures' => [
        'orders' => 'Orders placed', 'sold' => 'Orders sold', 'goods' => 'Price of goods', 'vat' => 'VAT paid by buyers', 'delivery' => 'Delivery charge', 'returned' => 'Goods returned',
        'commission' => 'Commission', 'commission_vat' => 'VAT on commission', 'tax' => 'Tax at source', 'stays' => 'Stays with you',
    ],
    'vat_note' => 'Buyers paid :vat VAT besides. It is owed to the government, so it is not counted as earned.',
    'ended' => 'How orders ended',
    'ended_rows' => ['taken' => 'Taken by the buyer', 'not_taken' => 'Not taken, came back', 'refused' => 'Refused or cancelled by you', 'cancelled' => 'Cancelled by the buyer', 'timed_out' => 'Time was over'],
    'ended_percent' => 'Buyers took :percent of every 100 orders.',
    'ended_none' => 'No order ended in this time.',
    'products' => 'Best products',
    'products_none' => 'Nothing was sold in this time.',
    'product_line' => ':qty :unit in :orders orders',
    'money' => 'Where the money is now',
    'money_rows' => [
        'waiting' => 'On the way, paid at the door', 'carried' => 'With the courier or your own man', 'owed' => 'The buyer pays later',
        'held' => 'Paid online, kept until the goods arrive', 'due' => 'Paid online, on its way to you now', 'released' => 'Paid online, sent to you',
    ],
    'dues' => 'You owe HisabDali', 'dues_over' => 'Paid too much to HisabDali', 'dues_limit' => 'limit :limit', 'dues_link' => 'See the account',
    'csv' => ['from' => 'From', 'to' => 'To', 'total' => 'Total'],
];
