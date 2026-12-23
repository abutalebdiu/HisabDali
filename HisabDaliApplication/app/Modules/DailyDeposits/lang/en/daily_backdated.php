<?php

// M38.05 Entries written later than their day. Added by hand (batch 22).

return [
    'title' => 'Backdated entries',
    'intro' => 'Every deposit, let-off or change that was written after its own day, and what was reversed later. Each one is in the audit log too.',
    'grace' => 'A deposit of yesterday written before :hour in the morning does not count as backdated.',
    'mark' => 'Backdated entry, written :days days later',
    'at_by' => ':at, :name',
    'why' => 'Reason: :reason',
    'no_reason' => 'No reason written',
    'ask' => 'Why do you write it later?',
    'ask_help' => 'This day was :days days ago. What you write now keeps this reason, your name and the time of writing.',
    'ask_help_form' => 'Write it when you give the date of an earlier day.',
    'day_changed' => 'Day changed',
    'from' => 'Written from',
    'to' => 'Until',
    'by' => 'Written by',
    'everybody' => 'Everybody',
    'show' => 'Show',
    'print' => 'Print',
    'none' => 'Nothing was backdated in this time.',
    'count' => ':count',
    'reversed' => 'Reversed',
    'columns' => ['written' => 'Written on', 'day' => 'For the day', 'days' => 'Days later', 'what' => 'What', 'driver' => 'Driver', 'amount' => 'Amount', 'by' => 'Written by', 'reason' => 'Reason'],
    'kinds' => ['deposit' => 'Deposit', 'waiver' => 'Let off', 'write_off' => 'Written off', 'stood' => 'Did not run', 'changed' => 'Due changed', 'again' => 'Back to the target', 'reversed' => 'Reversed later'],
    'did' => ['written' => 'written', 'stood' => 'set to "did not run"', 'changed' => 'due changed', 'again' => 'set back to the target', 'reversed' => 'reversed'],
    'audit' => 'Backdated :day: :what :days days later',
];
