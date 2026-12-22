<?php

// M79.06 Advances to employees: words in English. Added by hand (batch 19).

return [
    'title' => 'Advances to employees',
    'intro' => 'Give an advance or a loan; it is taken off the salary month by month. There is no interest.',
    'new' => 'Give an advance',
    'none' => 'There is no advance here.',
    'label' => 'Advance :number',
    'left' => 'Left',
    'left_sum' => 'Left with everybody',
    'back' => 'Come back',
    'a_month' => ':amount a month',
    'tabs' => ['open' => 'Running', 'asked' => 'Requests', 'done' => 'All back', 'other' => 'Cancelled and refused'],
    'states' => ['asked' => 'Waiting', 'refused' => 'Not approved', 'withdrawn' => 'Withdrawn', 'given' => 'Given', 'cancelled' => 'Cancelled'],
    'memo' => ['given' => 'Advance to an employee :number', 'back' => 'Advance of an employee back :number'],
    'fields' => [
        'employee_id' => 'Employee', 'amount' => 'Amount', 'plan_by' => 'How it comes back', 'months' => 'In how many months', 'instalment' => 'Amount a month', 'first_month' => 'From the salary of', 'reason' => 'Reason', 'account_id' => 'Account', 'day' => 'Date', 'note' => 'Remark',
        'number' => 'Number', 'state' => 'State', 'month' => 'Month', 'given_on' => 'Given on', 'asked_by' => 'Written by', 'entry_id' => 'Which payment',
    ],
    'plan_ways' => ['months' => 'In equal parts over some months', 'amount' => 'A fixed amount a month'],
    'help' => ['months' => 'In whole taka; the last month takes what is left.', 'reason' => 'You may leave it empty. Only those who may see salaries and the employee can read it.', 'room' => 'By the rules up to :amount more can be given now.', 'room_none' => 'This is over the limit of the rules. You can still give it.', 'room_unknown' => 'No salary is set, so the limit could not be checked.'],
    'show' => [
        'decide' => 'Look at the request', 'give' => 'Approve and pay out', 'refuse' => 'Do not approve', 'refuse_why' => 'Why it is not approved', 'own' => 'Nobody approves their own advance.', 'by_self' => 'from their own login', 'before' => 'taken from the earlier books; no money went out here',
        'plan' => 'Instalments to come', 'plan_help' => 'When the salary is too small, less is taken and the rest stays for the next month.', 'history' => 'What has come back', 'no_history' => 'Nothing has come back yet.', 'from_salary' => 'From the salary', 'in_money' => 'In money', 'undone' => 'undone', 'undo' => 'Undo', 'undo_why' => 'Why (at least 10 letters)',
        'pay_back' => 'Take money back', 'take' => 'Write it', 'put_off' => 'Put off a month', 'put_off_help' => 'Nothing is taken off the salary of that month.', 'put_off_do' => 'Put off', 'replan' => 'Change the instalment', 'replan_do' => 'Change', 'changes' => 'Changes of the plan', 'was_put_off' => ':month put off', 'was_replanned' => 'Instalment from :old to :new',
        'cancel' => 'Cancel the advance', 'cancel_help' => 'Cancel it if it was written by mistake. Once something has come back it cannot be cancelled. Give a reason of at least 10 letters.', 'cancel_do' => 'Cancel it',
    ],
    'adopt' => ['title' => 'Set instalments for an earlier advance', 'help' => 'This money stands in the main books already. With instalments it is taken off the salary; no new money goes out.', 'do' => 'Set the instalments'],
    'settings' => [
        'title' => 'Rules about advances', 'intro' => 'Set how employees get an advance.',
        'fields' => ['self_ask' => 'Employees can ask for an advance with their own login', 'limit_percent' => 'Most that one person may have out (percent of a month\'s pay)', 'over' => 'When it is more than the limit'],
        'help' => ['self_ask' => 'No money goes out before it is approved.', 'limit_percent' => '100 is one whole month\'s pay. 0 means no limit. Without a salary set there is nothing to check.'],
        'over' => ['warn' => 'Say so, but let it be given', 'refuse' => 'It cannot be given'],
    ],
    'done' => [
        'given' => 'The advance is written.', 'adopted' => 'The instalments of the earlier advance are set.', 'refused' => 'The request was not approved.', 'back' => 'The money back is written.', 'back_undone' => 'The money back was undone.', 'put_off' => 'The month was put off.', 'replanned' => 'The instalment was changed.', 'cancelled' => 'The advance was cancelled.',
        'asked' => 'The request was sent.', 'withdrawn' => 'The request was withdrawn.', 'settings' => 'The rules about advances were saved.',
    ],
    'audit' => [
        'asked' => 'Advance asked for :number: :name', 'given' => 'Advance given :number: :name', 'refused' => 'Advance not approved :number: :name', 'withdrawn' => 'Advance request withdrawn :number: :name', 'adopted' => 'Plan for an earlier advance :number: :name', 'paid_back' => 'Advance paid back :number: :name',
        'back_undone' => 'Advance payment undone :number: :name', 'put_off' => 'Instalment put off :number: :name', 'replanned' => 'Instalment changed :number: :name', 'cancelled' => 'Advance cancelled :number: :name',
    ],
];
