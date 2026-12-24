<?php

// M49.04 Passbooks of the members, accounts by SMS and the association by month. Labels in English, by hand (batch 30).

return [
    'title' => 'Passbooks of members',
    'intro' => 'Savings, shares and loans of everybody, read from the books. Press a name for the whole account.',
    'one' => 'Passbook: :name',
    'saving' => 'Savings', 'share' => 'Shares', 'loan' => 'Loan left', 'profit' => 'Shared profit to get', 'loan_help' => 'without service charge',
    'before' => 'Brought forward', 'after' => 'At the end', 'none' => 'Nothing is written in this time.', 'nothing_new' => 'Nothing new was written since the last print.',
    'no_loans' => 'You do not have the permission to see loans, so they are not shown here.',
    'undone' => 'Taken back: :what', 'hidden' => 'Account of a member, no permission to see it',
    'types' => ['coop_saving' => 'Savings taken', 'coop_saving_back' => 'Savings paid back', 'loan_given' => 'Loan given', 'loan_collected' => 'Loan instalment', 'coop_loan_let' => 'Loan let off', 'coop_profit' => 'Part of the profit of a year', 'coop_profit_pay' => 'Shared profit paid', 'opening_balance' => 'From the old book', 'other' => 'Another entry'],
    'paper' => ['title' => 'Passbook', 'member' => 'Member', 'number' => 'Number', 'guardian' => 'Father or husband', 'group' => 'Group', 'period' => 'Time', 'new' => 'New since the last print', 'day' => 'Date', 'words' => 'What', 'in' => 'In', 'out' => 'Back', 'held' => 'Held', 'fees' => 'Fees and fines', 'loan_out' => 'Loan given', 'loan_in' => 'Loan paid', 'loan_left' => 'Loan left', 'profit' => 'Profit', 'signed' => 'Signature of the member', 'society' => 'For the association', 'member_page' => 'Back to the page', 'mark' => 'It is printed; the next print goes on after this', 'papers' => ['a5' => 'A5', 'a4' => 'A4']],
    'print' => ['period' => 'Print this time', 'new' => 'Print only what is new', 'last' => 'Last print :date', 'never' => 'Not printed yet'],
    'lines' => ['fee' => 'Fee', 'fine' => 'Fine', 'loan_out' => 'Loan taken', 'loan_in' => 'Loan paid', 'profit_in' => 'Shared profit', 'profit_out' => 'Shared profit paid', 'in' => 'In', 'out' => 'Back'],
    'sms' => [
        'title' => 'Send accounts by SMS', 'help' => 'Only to those who agreed (the tick on the page of the member). Paid from the SMS the association bought. Look first, then send.',
        'text' => ':business: Member :number. :parts. Date :date', 'text_plain' => ':business: :parts. Date :date', 'saving' => 'Savings :sum', 'share' => 'shares :sum', 'loan' => 'loan left :sum',
        'look' => 'Look first', 'example' => 'This is what it says', 'cost' => ':segments SMS for :count people. You have :balance.', 'send' => 'Yes, send', 'again' => 'Choose others', 'not_enough' => 'There are not enough SMS.', 'buy' => 'Buy SMS', 'nobody' => 'Nobody to send to.', 'closed' => 'No SMS go out at night. Send between 9 in the morning and 8 in the evening.',
        'blocks' => ['not_agreed' => 'Did not agree', 'no_mobile' => 'No mobile, or SMS stopped', 'told' => 'Sent today'], 'pick_all' => 'Everybody who agreed',
        'monthly' => 'Send every month by itself', 'monthly_help' => 'With the tick, every member who agreed gets the account at the start of the month. Each one uses SMS of the association.',
    ],
    'sms_empty' => ['title' => 'No SMS left', 'body' => 'The monthly accounts of the members stand still. They go on when SMS are bought.'],
    'fields' => ['pick' => 'Members', 'until' => 'Time'],
    'columns' => ['label' => 'Month', 'members' => 'Members', 'saving_in' => 'Savings in', 'saving_out' => 'Savings back', 'saving' => 'Savings held', 'share' => 'Shares held', 'loan_given' => 'Loans given', 'loan_back' => 'Loans paid back', 'loan' => 'Loans out', 'fee' => 'Admission fees', 'fine' => 'Fines', 'charge' => 'Service charge', 'other_income' => 'Other income', 'cost' => 'Costs', 'money' => 'Cash and bank'],
    'report' => ['title' => 'The association by month', 'now' => 'At the end of the time', 'note' => 'All sums come from the books. "Held", "out" and "cash and bank" are of the last day of the month; the total has those of the last month.', 'print' => 'Print'],
    'done' => ['printed' => 'Written down. The next print goes on after this.', 'sms' => 'Sent to :sent, not sent to :failed.'],
    'errors' => ['sms_hours' => 'SMS can be sent from :from to :until o\'clock.', 'sms_nobody' => 'None of those you chose can get an SMS now.', 'sms_balance' => 'There are not enough SMS. Buy SMS first.'],
    'audit' => ['sms' => 'Accounts sent by SMS to :n members'],
];
