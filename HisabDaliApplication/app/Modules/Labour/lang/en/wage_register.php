<?php

// M07.02 Wage register for a period (FR-M07.02-13).
return [
    'title' => 'Wage register',
    'intro' => 'For a period: each worker\'s days, wages, payments and what is owed now.',
    'previous' => 'Previous period',
    'next' => 'Next period',
    'period' => ':from to :to',
    'col_worker' => 'Worker',
    'col_days' => 'Worker-days',
    'col_wage' => 'Wages',
    'col_paid' => 'Paid in period',
    'col_owed' => 'Owed now',
    'total_owed' => 'Owed now in all',
    'total' => 'Total',
    'contract_mark' => 'C',
    'card_line' => ':days days · wages :wage · paid :paid',
    'empty' => 'No workers or attendance in this period.',
    'owed_note' => '"Owed now" counts every wage and payment up to today, not only this period.',
    'weekdays' => [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'],
];
