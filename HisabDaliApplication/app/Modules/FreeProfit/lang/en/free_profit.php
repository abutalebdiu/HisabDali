<?php

// M47.06 Profit of projects and money from abroad. Added by hand (batch 29).
return [
    'title' => 'Profit of projects',
    'by' => ['project' => 'Project', 'client' => 'Client', 'source' => 'Where from', 'month' => 'Month', 'year' => 'Fiscal year'],
    'see_by' => 'Put together by',
    'cols' => ['invoiced' => 'Invoices', 'income' => 'Other income', 'rate' => 'Gained or lost on rates', 'market' => 'Marketplace fees', 'transfer' => 'Withdrawal fees', 'team' => 'Team', 'other' => 'Other costs', 'cost' => 'All costs', 'profit' => 'Profit', 'margin' => 'Percent', 'hours' => 'Hours', 'an_hour' => 'Left for an hour'],
    'none' => 'Nothing was written in this time.',
    'left' => 'Profit so far', 'loss' => 'Loss so far', 'where' => 'How it adds up', 'by_month' => 'By month', 'details' => 'Page of the project',
    'how' => 'All in taka, at the rates in the books. Work that is not invoiced yet is not counted. The worth of your own work is not taken as a cost.',
    'rest' => 'Costs without a project', 'rest_help' => 'Costs such as internet, rent or salaries that name no project. They are not shared out.', 'rest_income' => 'Income without a project', 'whole' => 'Left all together',
    'foreign' => [
        'title' => 'List of foreign earnings', 'open' => 'See the list of foreign earnings',
        'cols' => ['day' => 'Day', 'from' => 'From', 'sum' => 'Foreign money', 'rate' => 'Rate', 'taka' => 'Came in', 'tax' => 'Tax the bank took', 'account' => 'Into', 'certificate' => 'Certificate no.', 'paper' => 'Paper', 'number' => 'Voucher'],
        'months' => ['month' => 'Month', 'sum' => 'Foreign money', 'taka' => 'Came in', 'tax' => 'Tax the bank took', 'incentive' => 'Cash incentive got', 'missing' => 'Papers missing'],
        'paper_yes' => 'Here', 'paper_no' => 'Not yet', 'missing' => 'Papers missing', 'missing_line' => 'The paper of the bank is missing for :n of them. Those stand on top.', 'by_month' => 'By month', 'each' => 'Each one', 'none' => 'No money from abroad was written in this time.',
        'note' => 'Please note', 'no_word' => 'This list only shows what was written. The software does not know which income is taxed and which is not; a tax adviser looks at that.', 'keep' => 'Keep the certificates of the bank.', 'wallet_only' => 'Money that only stands in a wallet is not here; it comes on the day it reaches the bank.',
    ],
    'adviser' => ['title' => 'What the tax adviser said', 'help' => 'To remember it. Whatever is written here changes no figure.', 'fields' => ['adviser_words' => 'What was said', 'adviser_name' => 'Name of the adviser', 'adviser_on' => 'On which day'], 'said' => ':name, :date', 'write' => 'Write or change', 'done' => 'Saved.'],
];
