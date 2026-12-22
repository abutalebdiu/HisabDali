<?php

// M79.09 Paying employees: words in English. Added by hand (batch 19).

return [
    'title' => 'Payments to employees',
    'intro' => 'All money paid to employees.',
    'none' => 'Nobody was paid in this time.',
    'sum' => 'Total in this time',
    'new' => 'Pay employees',
    'new_one' => 'Pay :name',
    'new_run' => 'Pay from :run',
    'new_intro' => 'Tick the people you pay. When you pay less, the rest stays owed.',
    'nobody_owed' => 'Nobody is owed any pay now.',
    'open' => 'Open',
    'tick_all' => 'Tick everybody',
    'memo' => 'Pay of an employee :number',
    'for' => 'For',
    'for_other' => 'Other money owed',
    'states' => ['done' => 'Paid', 'undone' => 'Undone'],
    'fields' => ['employee' => 'Employee', 'people' => 'Employees', 'amount' => 'Amount', 'account_id' => 'From account', 'day' => 'Date', 'reference' => 'Transaction number', 'note' => 'Note', 'number' => 'Number', 'state' => 'State', 'months' => 'Taken back in how many months', 'first_month' => 'From the salary of', 'by' => 'Written by', 'reason' => 'Reason'],
    'help' => ['reference' => 'The number of the bank, bKash or Nagad, if there is one.'],
    'more' => ['title' => 'When you pay more than is owed', 'label' => 'Write what is over as an advance', 'help' => 'Without the tick, more than is owed is not taken.'],
    'undo' => ['title' => 'Undo the payment', 'help' => 'Undo it if it was a mistake. The money is back in the account and owed to the employee again. Give a reason of at least 10 letters.', 'do' => 'Undo', 'was' => 'Undone by :name, :day'],
    'done' => ['paid' => ':count paid, :sum in all.', 'more' => 'What was over is written as advance :number.', 'again' => 'This payment was written already. It was not written twice.', 'undone' => 'The payment was undone.'],
    'errors' => ['amount' => 'Write how much you pay.'],
    'audit' => ['paid' => 'Pay given :number: :name', 'undone' => 'Pay undone :number: :name'],
];
