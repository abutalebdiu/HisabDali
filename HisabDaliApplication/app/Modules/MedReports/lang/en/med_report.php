<?php

/** Sales, profit and losses of a pharmacy (M83). Written by hand (batch 46). */
return [
    'columns' => ['day' => 'Date', 'sold' => 'Sold', 'back' => 'Returns of sales', 'cost' => 'Buying price of what was sold', 'gain' => 'Left after the buying price', 'other' => 'Other income', 'lost' => 'Spoilt and out of date', 'spent' => 'Other costs', 'left' => 'Left after all costs', 'less' => 'Discount', 'taken' => 'Money taken', 'bought' => 'Bought'],
    'top' => ['sold' => 'Sold', 'gain' => 'After the buying price', 'taken' => 'Money taken', 'owed' => 'Still owed on these bills'],
    'sum' => 'At a glance',
    'less' => 'Discount given: :sum. The figures above are after discount.',
    'parts' => 'What was sold',
    'by' => ['medicine' => 'By medicine', 'form' => 'By form', 'company' => 'By company', 'unit' => 'Piece, strip, box'],
    'untold' => 'Not told',
    'rest' => 'Returns, bills taken back and other days',
    'rest_more' => 'All other medicines',
    'money' => 'Where the money went',
    'costs' => 'Other costs',
    'companies' => 'With companies',
    'with' => ['bought' => 'Bought (less returns)', 'owed' => 'Owed at the end of the day', 'waits' => 'Given back, no answer yet (at buying price)'],
    'losses' => 'Out of date and spoilt',
    'loss' => ['thrown' => 'Thrown away (at buying price)', 'given' => 'Given back to companies (at buying price)', 'less' => 'Taken off what is owed for returns', 'cash' => 'Got in hand for returns', 'goods' => 'Goods that came instead or came back', 'gap' => 'Not made good by companies'],
    'none' => 'Nothing was written in this time.',
    'days' => 'Day by day',
    'write_cost' => 'Write a cost',
    'to_returns' => 'See returns and exchanges',
    'to_companies' => 'See the accounts with companies',
    'help' => 'By the day a bill is written, paid or not. "Money taken" holds old dues that were collected too. The buying price of a medicine counts as a cost when it is sold. What was given back to a company is not counted as a loss before the company has answered.',
    'no_pay' => 'Pay of staff is not in these figures, so what is left after all costs is not shown.',
    'card' => ['sold' => 'Sold today', 'taken' => 'Money taken today', 'soon' => 'Soon out of date (batches)', 'over' => 'Out of date (batches)', 'low' => 'Running low (things)', 'owed' => 'Owed to companies'],
    'home' => ['sell' => 'Sell', 'generic' => 'Search by generic', 'buy' => 'Buy medicine', 'expiry' => 'Expiry'],
];
