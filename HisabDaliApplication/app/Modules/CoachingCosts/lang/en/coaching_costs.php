<?php

/** M74.05 Rent and other costs of a coaching centre. Added by hand (batch 44). */
return [
    'title' => 'Rent and other costs',
    'intro' => 'Press the button of the cost, write how much, save.',
    'home' => 'Costs',
    'nav' => ['name' => 'Accounts of the centre', 'costs' => 'Costs', 'profit' => 'Profit by batch', 'pay' => 'Pay of teachers', 'bills' => 'Bills of every month'],
    'write' => 'What did you spend on?',
    'kinds' => ['rent' => 'Rent', 'power' => 'Electricity and internet', 'sheet' => 'Sheets and printing', 'promo' => 'Advertising', 'repair' => 'Repairs', 'office' => 'Office', 'other' => 'Another cost'],
    'whole' => 'The whole centre',
    'pay' => ['now' => 'Paid now', 'owed' => 'Still owed'],
    'before' => 'Month before', 'after' => 'Next month', 'total' => 'All costs', 'last' => ':sum in the month before', 'this_month' => 'This month', 'month_before' => 'Month before',
    'by_kinds' => 'What it went on', 'by_batches' => 'For whom', 'list' => 'Costs written', 'all' => 'Show all', 'none' => 'No cost is written here yet.',
    'pay_apart' => 'The pay of teachers is not in here; it has a page of its own.',
    'undo' => 'Take it back', 'taken_back' => 'Taken back', 'owed' => ':sum still owed',
    'columns' => ['day' => 'Day', 'number' => 'Number', 'label' => 'Kind of cost', 'batch' => 'Batch', 'party' => 'From whom', 'words' => 'What for', 'sum' => 'Taka'],
    'fields' => ['amount' => 'How much', 'day' => 'Day', 'pay' => 'Was it paid?', 'account_id' => 'Paid from', 'batch' => 'For whom', 'heading_id' => 'Heading', 'words' => 'What for', 'party_id' => 'Which shop or person', 'who' => 'Or write a new name', 'why' => 'Why take it back', 'kind' => 'Kind of cost', 'form_key' => 'Form'],
    'help' => ['words' => 'For example: the November bill, 200 sheets. Do not write the name of a student.', 'who' => 'When it is still owed, we need to know to whom. When it is paid now you may leave it empty.', 'batch' => 'Choose a batch when the cost is only for that batch; it then counts in what that batch leaves over.', 'bills' => 'Does a cost like the rent come every month? Write it once and be reminded before its day:'],
    'done' => ['written' => 'A cost of :sum is written. Number :number.', 'undone' => ':number was taken back, the money is where it was.'],
    'errors' => ['heading' => 'Choose the heading of this cost from the list.', 'account' => 'Choose where the money was paid from.', 'batch' => 'This batch is no longer on the list. Choose again.', 'supplier' => 'Choose a name from the list or write a new one.', 'who' => 'When it is still owed, write to whom.', 'not_yours' => 'You can only take back what you wrote yourself today. Ask the owner or manager for anything else.'],
];
