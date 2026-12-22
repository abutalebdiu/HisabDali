<?php

// M18.06 Checking against the payment companies' statements, in English. Added by hand (batch 16).

return [
    'title' => 'Check with the gateway',
    'intro' => 'Download the list of transactions (CSV or Excel) from the page of bKash, Nagad or the card company and put it in here. Each of theirs is compared with ours and the differences are shown. No payment is changed by it.',
    'new' => 'New list', 'compare' => 'Compare', 'empty' => 'No list was put in yet.', 'days' => 'Days', 'lines' => 'Transactions',
    'columns_title' => 'Which column holds what (only when it is not found)',
    'columns_help' => 'Columns are found by their headings. If not, count from the left and write the number of the column.',
    'columns' => ['date' => 'Date', 'txn' => 'Transaction ID', 'amount' => 'Amount', 'fee' => 'Company fee', 'type' => 'Type', 'status' => 'Status'],
    'fields' => ['gateway' => 'Gateway', 'from_on' => 'First day', 'to_on' => 'Last day', 'file' => 'File', 'note' => 'Why it is so', 'close_note' => 'Closing words (needed when something of ours is not in their list)'],
    'states' => ['open' => 'Being compared', 'closed' => 'Finished'],
    'to_look' => ':count to look at', 'count' => ':count transactions', 'row' => 'Row :row',
    'sums' => ['payments' => 'Paid by buyers', 'refunds' => 'Refunds', 'payouts' => 'Sent to sellers', 'other' => 'Nowhere with us', 'fee' => 'Fee they took', 'fee_expected' => 'Fee by the agreement', 'problems' => 'Differences', 'missing' => 'Not in their list'],
    'kinds' => ['payment' => 'Payment', 'refund' => 'Refund', 'payout' => 'Sent to a seller'],
    'missing_title' => 'With us, but not in their list', 'missing_help' => 'One of late in the day can be in the list of the next day. If not, ask the company.',
    'left_title' => ':count rows could not be read',
    'show' => ['problems' => 'Differences only', 'all' => 'All'], 'look' => 'Compare again', 'all_ok' => 'Everything agrees.',
    'theirs' => 'Theirs', 'ours' => 'Ours', 'result' => 'Agrees?',
    'results' => ['ok' => 'Agrees', 'amount' => 'Another amount', 'state' => 'We have it as not done', 'twice' => 'Twice in the list', 'unknown' => 'Nowhere with us'],
    'write_note' => 'Write why', 'close' => 'Finish', 'close_help' => 'Put each difference right or write why it is so. Then finish. It cannot be changed afterwards.', 'remove' => 'Wrong file, take it away',
    'done' => ['made' => 'Compared. Differences are below.', 'looked' => 'Compared again.', 'noted' => 'The reason is written.', 'closed' => 'Finished.', 'removed' => 'Taken away.'],
    'errors' => [
        'file' => 'The file could not be read. :why', 'empty' => 'No transactions were found in the file.', 'columns' => 'These columns were not found: :list. Write their numbers below and try again.',
        'overlap' => 'There is a list of these days already.', 'closed' => 'This list is finished.', 'open_lines' => 'Some differences have no reason yet.', 'note' => 'Something of ours is not in their list, or rows could not be read. Write why.',
    ],
    'audit' => ['made' => 'Gateway list put in: :name', 'closed' => 'Gateway list finished: :name', 'removed' => 'Gateway list taken away: :name'],
];
