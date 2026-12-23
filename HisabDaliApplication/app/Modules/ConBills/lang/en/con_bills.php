<?php

// M45.05 Running bills, money of clients, retention, securities and deductions of a contractor. Added by hand (batch 28).
return [
    'title' => 'Running bills and payments',
    'intro' => 'Running bills, money of clients, retention, and the VAT and income tax taken off your bills.',
    'new' => 'New bill',
    'take_money' => 'Money came in',
    'none' => 'No bill written yet.',
    'none_here' => 'No bill in this list.',
    'all_projects' => 'All projects',
    'project' => 'Project',
    'client' => 'Client',
    'project_page' => 'All bills and money of this project',
    'nav' => ['bills' => 'Bills', 'dues' => 'Dues', 'securities' => 'Securities', 'deductions' => 'VAT and tax taken off', 'report' => 'Report'],
    'show' => ['all' => 'All', 'draft' => 'Drafts', 'sent' => 'Given to the client', 'due' => 'Money due', 'certified' => 'Passed', 'cancelled' => 'Cancelled'],
    'bill_label' => ['running' => 'Running bill :no', 'final' => 'Final bill (:no)'],
    'states' => ['draft' => 'Draft', 'sent' => 'Given to the client', 'certified' => 'Passed', 'cancelled' => 'Cancelled'],
    'kinds' => [
        'bill' => 'Money for bills', 'advance' => 'Advance for the work', 'retention' => 'Retention given back', 'security' => 'Security given back',
        'advance_back' => 'Advance given back to the client', 'retention_lost' => 'Retention that will not come back', 'security_lost' => 'Security that will not come back', 'vat_settled' => 'VAT taken off, settled', 'tax_settled' => 'Income tax taken off, settled',
    ],
    'reversed' => 'Taken back',
    'figures' => [
        'contract' => 'Contract', 'billed' => 'Bills passed', 'left_to_bill' => 'Left to bill', 'received' => 'Money received', 'due' => 'Due on bills', 'retention' => 'Retention held', 'security' => 'Security given', 'advance_left' => 'Advance not yet taken off', 'vat' => 'VAT taken off', 'tax' => 'Income tax taken off',
    ],
    'due_of' => ':amount due',
    'paid_off' => 'Paid',
    'reason' => 'Reason',
    'by' => 'Written by :name',
    'voucher' => 'Voucher',
    'pick' => ['help' => 'For which project?', 'go' => 'Go on', 'none' => 'No project is open. Write a project first.', 'to_projects' => 'List of projects'],

    'fields' => [
        'billed_on' => 'Day of the bill', 'is_final' => 'This is the final bill', 'from_day' => 'From', 'to_day' => 'Until', 'upto' => 'All work so far (taka)', 'this' => 'Work of this bill (taka)', 'client_ref' => 'Reference or measurement book number', 'note' => 'Note',
        'lines' => 'List of work', 'what' => 'Work', 'quantity' => 'Quantity', 'unit' => 'Unit', 'rate' => 'Rate', 'amount' => 'Amount', 'sent_on' => 'Day it was given', 'day' => 'Day',
        'retention' => 'Kept back', 'advance' => 'Taken off for the advance', 'other' => 'Other deduction', 'other_words' => 'What the other deduction is for', 'bill_id' => 'For which bill', 'security_id' => 'Which security', 'account_id' => 'Where the money went', 'cash' => 'Money received',
        'vat' => 'VAT taken off', 'tax' => 'Income tax taken off', 'vat_no' => 'Number of the VAT certificate (Mushak-6.6)', 'tax_no' => 'Number of the tax challan', 'vat_on' => 'Day of the certificate', 'tax_on' => 'Day of the challan', 'got' => 'I have the paper', 'no' => 'Number of the paper', 'on' => 'Day of the paper', 'why' => 'Reason', 'words' => 'Note', 'ids' => 'Rows', 'to' => 'Where it goes',
    ],

    'form' => [
        'of' => ':bill of :project', 'edit' => 'Change :bill',
        'before' => ':amount was billed before this. Fill in one of the two boxes; the other is worked out.', 'first' => 'This is the first bill. One of the two boxes is enough.',
        'contract' => 'Contract :amount, left to bill :left.', 'no_contract' => 'No contract sum is written for this project yet.',
        'lines_help' => 'Write the work piece by piece here if you like. Leave the boxes above empty then, and the total is the work of this bill.', 'more' => '5 more rows', 'extra' => 'Period, reference and note', 'final_help' => 'No running bill can be written after the final bill.',
        'save' => 'Save as a draft', 'over_ok' => 'I know it is more than the contract. This sum is right.',
    ],

    'one' => [
        'this' => 'Work of this bill', 'before' => 'Bills before', 'upto' => 'All work so far', 'claimed' => 'Claimed', 'claimed_upto' => 'Claimed (all work)', 'certified' => 'Passed', 'payable' => 'To come', 'due' => 'Still due', 'period' => ':from until :to', 'sent_on' => 'Given to the client', 'certified_on' => 'Passed',
        'send' => 'Given to the client', 'send_help' => 'With the day written down you can see later how long a bill has been waiting.',
        'certify' => 'The bill was passed', 'certify_help' => 'Write what the client or the engineer passed. From here the bill goes into the books.', 'certify_this' => 'Passed of this bill', 'certify_upto' => 'Or all work passed so far', 'certify_same' => 'Leave both boxes empty to take the whole :amount.',
        'retention_help' => 'Left empty, the agreed :percent% is taken (:amount of the whole bill). Write 0 when nothing is kept back.', 'retention_none' => 'No percent is agreed for this project. Write the sum if something is kept back.', 'advance_help' => ':amount not taken off yet.', 'certify_save' => 'Write as passed',
        'earlier' => 'Pass :bill first, then this one.', 'take_back' => 'Take back the passing', 'take_back_help' => 'The voucher is reversed and the bill waits for the client again.', 'cancel' => 'Cancel the bill', 'cancel_help' => 'Only the last bill can be cancelled; its number is used again.',
        'payments' => 'Money received on this bill', 'no_payments' => 'No money written yet.', 'print' => 'Print',
        'vat' => 'VAT is on for your business. VAT of a running bill is not worked out here: the whole bill is written as income. Ask your accountant whether the rates of government work include VAT and how to show it.',
    ],

    'money' => [
        'title' => 'Money of a client', 'from' => 'From :client', 'what_for' => 'What is the money for?', 'due_now' => ':amount due on passed bills', 'held_now' => ':amount held', 'nothing' => 'Nothing to receive here at the moment.', 'oldest' => 'The oldest bill first',
        'cut' => 'What the client took off', 'cut_help' => 'Type the sums from the client\'s paper. The software assumes no rate.', 'retention_more' => 'More kept back', 'sum' => 'Total', 'sum_help' => 'Money received and sums taken off pay the bill together.',
        'advance_help' => 'Money before the work. It can be taken off when the next bills are passed.', 'security_help' => 'Write only what came back. If the rest will not come, write that on the page of securities.', 'save' => 'Save',
        'cash' => 'Money received', 'whole' => 'In all', 'bills' => 'Bills it went to', 'take_back' => 'Take back this entry', 'settled_rows' => 'What was settled',
    ],

    'dues' => [
        'title' => 'Bills clients still owe', 'help' => 'Money of passed bills that has not come yet, and since when. Retention is not in it.', 'none' => 'Nothing is due on passed bills.', 'days' => ':n days', 'total' => 'Due in all',
        'less' => 'The account of :client shows :amount due in all, less than the bills. Money may have been taken on another page; take that back and write it here so that it fits the bills.', 'all' => 'All dues',
    ],
    'buckets' => ['0_30' => 'Up to 30 days', '31_90' => '31 to 90 days', '91_plus' => 'More than 90 days'],

    'security' => [
        'title' => 'Retention and securities', 'new' => 'Write a security', 'retention_title' => 'Retention kept back from bills', 'given_title' => 'Tender and performance security', 'none_retention' => 'No client holds retention.', 'none' => 'No security written.', 'show_all' => 'Show those given back too', 'show_open' => 'Only those still open',
        'due_on' => 'Should come back on :day', 'due_later' => 'The day is set when the work is handed over', 'late' => 'Past its day', 'ends' => 'Last day :day', 'got' => 'It came back', 'held' => 'Still held', 'of' => 'of :all',
        'kinds' => ['tender' => 'Tender security', 'performance' => 'Performance security', 'other' => 'Other security'], 'forms' => ['money' => 'Money', 'guarantee' => 'Bank guarantee'], 'states' => ['open' => 'Held', 'part' => 'Partly back', 'late' => 'Past its day', 'done' => 'Over', 'void' => 'Taken back'],
        'fields' => ['project_id' => 'Project', 'kind' => 'Security for', 'form' => 'Given as', 'amount' => 'Sum', 'given_on' => 'Day it was given', 'ends_on' => 'Last day, or day it should come back', 'account_id' => 'Paid from', 'bank' => 'Bank', 'number' => 'Number of the pay order or guarantee', 'note' => 'Note'],
        'create_help' => 'If there is no project yet at the time of the tender, write one first that has not started.', 'guarantee_help' => 'A bank guarantee is only written down and does not go into the books. The app reminds you before its last day. Write the bank\'s charges as a cost of the site.', 'save' => 'Save',
        'change' => 'Change the day or number', 'close' => 'The guarantee came back or ended', 'close_help' => 'There are no more reminders after this.', 'closed' => 'Over since :day', 'steps' => 'What came back or will not',
        'lose' => 'This money will not come back', 'lose_help' => 'What will not come back is written as a cost of the project. Write it only when you are sure; a mistake can be taken back.', 'lose_save' => 'Write as a cost', 'take_back' => 'Take back this security', 'take_back_help' => 'If it was written by mistake, the voucher is reversed.',
    ],

    'deduction' => [
        'title' => 'VAT and income tax taken off bills', 'vat' => 'VAT taken off bills', 'tax' => 'Income tax taken off bills', 'all' => 'Both', 'vat_short' => 'VAT', 'tax_short' => 'Income tax', 'only_missing' => 'Only those without a paper', 'none' => 'Nothing was taken off in this time.', 'years' => 'Fiscal year',
        'got' => 'Paper in hand', 'missing' => 'Paper missing', 'missing_n' => ':n papers missing', 'write' => 'About the paper', 'total' => 'In all', 'apart' => 'Kept apart', 'done' => 'Cost or settled',
        'where' => ['apart' => 'Kept apart', 'cost' => 'Written as a cost', 'settled' => 'Settled', 'owner' => 'On the owner\'s account'],
        'undecided' => 'How VAT and income tax taken off are treated is not decided yet. For now they are kept apart and are no cost. Talk to your accountant and set it on the page of rules.', 'to_settings' => 'Page of rules',
        'settle' => 'Settle what is kept apart', 'settle_help' => 'Pick the rows that were used in a return, or that will not come back. Write them the way your accountant said.', 'settle_none' => 'Nothing is kept apart.', 'to' => ['cost' => 'As a cost of the project', 'owner' => 'As the owner\'s own tax (drawings of the owner)'], 'settle_save' => 'Settle the picked rows',
    ],

    'settings' => [
        'title' => 'VAT and income tax taken off bills, and securities', 'help' => 'How VAT and income tax taken off government bills are treated is for the accountant to decide. A change here is for new entries only; the ones before stay as they are.',
        'bill_vat_as' => 'VAT taken off', 'bill_tax_as' => 'Income tax taken off', 'ways' => ['none' => 'Not decided yet', 'apart' => 'Keep apart (settle later)', 'cost' => 'Take as a cost of the project'], 'security_notice' => 'Remind in the app of the last day of guarantees and of securities that should come back', 'guarantee_days' => 'Days before a guarantee ends', 'notice_help' => 'In the app only, no SMS. It is told once more 7 days before.',
    ],

    'give_back' => ['title' => 'Give the unused advance back to the client', 'help' => 'Advance not taken off the bills: :amount. More cannot be given back.', 'account' => 'Paid from', 'save' => 'It is given back, write it', 'cash' => 'Money given'],
    'receipt' => ['title' => 'Money receipt', 'title_back' => 'Receipt for an advance given back', 'print' => 'Print a receipt', 'from' => 'Received from', 'to' => 'Paid to', 'work' => 'Work', 'for' => 'What for', 'note' => 'Note', 'whole' => 'Whole sum', 'vat' => 'VAT taken off', 'tax' => 'Income tax taken off', 'retention' => 'Kept back', 'other' => 'Other deduction', 'received' => 'Money received', 'given' => 'Money given back', 'in_words' => 'In words', 'whole_in_words' => 'Whole sum in words', 'reversed' => 'Cancelled', 'to_entry' => 'Back', 'papers' => ['a4' => 'A4', 'a5' => 'A5', 'thermal80' => '80 mm']],
    'paper' => ['title' => 'Running bill', 'client' => 'To', 'work' => 'Work', 'site' => 'Site', 'work_order' => 'Work order number', 'tender' => 'Tender number', 'contract' => 'Contract', 'period' => 'Period', 'ref' => 'Reference', 'no' => 'No.', 'upto' => 'All work so far', 'before' => 'Bills before', 'this' => 'Work of this bill', 'retention' => 'Retention', 'advance' => 'Taken off for the advance', 'other' => 'Other deduction', 'payable' => 'Payable', 'in_words' => 'In words', 'draft' => 'Draft', 'cancelled' => 'Cancelled', 'to_bill' => 'Back to the bill', 'after_tax' => 'The client takes off VAT and income tax as the rules say.'],

    'columns' => ['day' => 'Day', 'project' => 'Project', 'client' => 'Client', 'bill' => 'Bill', 'gross' => 'Bill passed', 'retention' => 'Kept back', 'advance' => 'For the advance', 'other' => 'Other deduction', 'payable' => 'To come', 'due' => 'Due', 'days' => 'Days', 'what' => 'What', 'ends_on' => 'Due back or last day', 'state' => 'State', 'held' => 'Held', 'guarantee' => 'Bank guarantee', 'paper_no' => 'Number of the paper', 'paper_on' => 'Day of the paper', 'paper' => 'Paper', 'where' => 'In the books', 'vat' => 'VAT', 'tax' => 'Income tax'],

    'done' => [
        'given_back' => 'The money given back is written.', 'saved' => 'The bill is saved.', 'sent' => 'The day is written down.', 'certified' => 'The bill is passed and in the books.', 'cancelled' => 'The bill is cancelled.', 'uncertified' => 'The passing is taken back. The bill waits for the client again.', 'money' => 'The money is written down.', 'lost' => 'Written as a cost.', 'reversed' => 'The entry is taken back.',
        'paper' => 'The paper is written down.', 'security' => 'The security is written down.', 'security_changed' => 'Changed.', 'closed' => 'The guarantee is over.', 'settled' => 'The picked rows are settled.', 'settings' => 'Saved. It is for new entries.',
    ],

    'errors' => [
        'more_than_advance' => 'On :day the advance that can go back is :amount. More cannot be written.', 'form' => 'This form is out of date. Open the page again.', 'account' => 'Pick the account of the money.', 'amount' => 'Write the sum.', 'reason' => 'Write a reason.',
        'closed' => 'The project is ":state" now. Nothing new can be written.', 'state' => 'The bill is ":state" now. This cannot be done.', 'after_final' => 'The final bill of this project is written already.', 'final_not_last' => 'There are bills after this one, so it cannot be the final bill.',
        'sum' => 'Write what the work of this bill is worth.', 'below_before' => ':amount is billed already. All work so far has to be more than that.', 'differ' => 'The two boxes do not agree. By all work so far this bill is :this. Leave one box empty.', 'lines_differ' => 'The list of work adds up to :lines, but the bill is :bill. Leave the sum empty to take the total of the list.', 'later_below' => 'With this sum the next bill would be less than what is before it. Change the next bill first.',
        'over_contract' => 'All bills would be :upto, the contract is :contract. Write extra work on the project first, or tick the box below.', 'period' => 'The end cannot be before the start.', 'sent_before' => 'The bill is of :day. It cannot be given before that.', 'day_before' => 'The bill is of :day. It cannot be passed before that.',
        'not_last' => 'Only the last bill can be cancelled.', 'earlier_first' => 'Pass :bill first, then this one.', 'advance_more' => ':amount of the advance is left to take off.', 'too_much' => 'All deductions together are more than the bill (:amount).', 'other_words' => 'Write what the other deduction is for.',
        'no_due' => 'Nothing is due on passed bills.', 'more_than_due' => ':amount is due on the bills. Money received and sums taken off cannot be more together. Write anything more as an advance.', 'party_less' => 'The account of this client shows :amount due in all. If money was taken on another page, settle that first.', 'before_bill' => ':bill was passed on :day. The money cannot be of a day before that.',
        'security' => 'Pick the security.', 'more_than_held' => ':amount is held. It cannot be more.', 'before_given' => 'The security was given on :day. The day cannot be before that.', 'ends_on' => 'Write the last day of the guarantee.', 'ends_before' => 'The last day cannot be before the day it was given.', 'not_guarantee' => 'This security was given in money. Press "It came back" when the money is there.',
        'pick' => 'Pick at least one row. If the list has changed, open the page again.', 'settled' => 'One of the picked rows is settled already. Open the page again.', 'owner_tax' => 'Only income tax can go to the owner\'s account.', 'owner_only' => 'Only the owner can take something to the owner\'s account.', 'before_taken' => 'The last of the picked sums was taken off on :day. The day cannot be before that.',
        'later_bill_first' => 'A later bill is passed. Take that back first.', 'payment_first' => 'Money is written on this bill. Take that entry back first.', 'retention_first' => 'Some of the retention came back or was written off. Take that entry back first.', 'settled_first' => 'The VAT or income tax of this entry is settled. Take that back first.', 'advance_used' => 'Some of this advance was taken off a bill. Take back the passing of that bill first.', 'security_first' => 'Some of this security came back or was written off. Take that entry back first.',
        'voucher_sides' => 'The two sides of the voucher do not agree.', 'voucher_parts' => 'Project and client of the voucher do not fit.',
    ],

    'audit' => [
        'bill_created' => ':project: :bill written', 'bill_updated' => ':project: :bill changed', 'bill_sent' => ':project: :bill given to the client', 'bill_certified' => ':project: :bill passed, :amount', 'bill_cancelled' => ':project: :bill cancelled',
        'security_given' => ':project: :kind (:form) :amount', 'security_changed' => ':project: day or number of the :kind changed', 'security_closed' => ':project: :kind (:form) over', 'paper_got' => ':project: paper of :kind in hand', 'paper_missing' => ':project: paper of :kind marked as missing',
    ],

    'news' => ['guarantee_title' => 'A bank guarantee ends soon', 'guarantee' => 'The guarantee for :project ends on :day, in :n days. Extend it if you need it.', 'late_title' => 'Securities that should have come back', 'late' => ':n securities or retentions should have come back by now.'],
];
