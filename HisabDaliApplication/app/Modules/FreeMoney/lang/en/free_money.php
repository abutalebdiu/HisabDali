<?php

// M47.03 Marketplaces and wallets of a freelancer. Added by hand (batch 29).

return [
    'title' => 'Marketplaces and wallets',
    'help' => 'What stands at places like Upwork, Fiverr and Payoneer, what was taken out and what fees it cost. Everything is typed by hand; never write a password or a key here.',
    'nav' => ['index' => 'Wallets', 'withdrawals' => 'Money taken out', 'fees' => 'Fees', 'rates' => 'Exchange rates'],
    'kinds' => ['marketplace' => 'Marketplace', 'payment' => 'Payment wallet', 'bank_abroad' => 'Bank abroad'],
    'moves' => ['opening' => 'There at the start', 'receipt' => 'From a client', 'refund' => 'Back to a client', 'withdraw' => 'Taken out', 'transfer' => 'Between wallets', 'fee' => 'Fee', 'bought' => 'Bought', 'correction' => 'Counted'],
    'states' => ['way' => 'On the way', 'arrived' => 'Arrived', 'cancelled' => 'Cancelled'],
    'lines' => ['left' => 'left the wallet', 'gained' => 'gained on the rate', 'got' => 'What came', 'fee' => 'Fee of taking it out', 'tax' => 'Tax the bank took', 'lost' => 'Lost on the rate'],
    'index' => [
        'new' => 'New wallet', 'none' => 'No wallet is written down yet. Start with the place where money of clients comes in.', 'total' => 'All wallets together, in taka as booked', 'booked' => 'Booked at :amount',
        'on_way' => 'On the way', 'way_since' => 'since :day', 'way_row' => 'From :wallet to :to', 'closed' => 'Closed', 'missing' => 'Papers of the bank not received: :n', 'came' => 'It came, write it',
    ],
    'show' => [
        'holds' => 'Holds now', 'booked' => 'In taka as booked', 'average' => 'Average rate', 'free' => 'May be taken out', 'withdraw' => 'Take money out', 'moves' => 'All entries', 'none' => 'Nothing is written down yet.', 'edit' => 'Change name and fee', 'usual_fee' => 'Usual fee :percent%',
        'close' => 'No longer in use', 'close_help' => 'An empty wallet can be closed; old entries stay.', 'reopen' => 'Use it again', 'is_closed' => 'This wallet is closed.', 'reversed' => 'taken back',
        'receive_help' => 'Money of a client that comes into the wallet is written on the page of the invoice.',
    ],
    'form' => ['new' => 'New wallet', 'edit' => 'Change wallet', 'opening' => 'If something stands there now', 'opening_help' => 'In the money of the wallet, with the rate of that day. Leave it empty if there is nothing.', 'usual_fee_help' => 'What the marketplace usually keeps, in percent. Only a reminder; the real fee is typed each time.', 'currency_help' => 'It cannot be changed later. Write another wallet for another currency.', 'no_keys' => 'The name only. Do not write a password, a code or a card number.'],
    'fields' => [
        'name' => 'Name', 'kind' => 'Kind', 'currency' => 'Currency', 'usual_fee' => 'Usual fee (%)', 'note' => 'Note', 'opening' => 'How much is there', 'opening_rate' => 'Rate (taka for one unit)', 'opening_day' => 'On which day',
        'amount' => 'How much', 'rate' => 'Rate (taka for one unit)', 'day' => 'Day', 'words' => 'What for', 'project_id' => 'Project', 'account_id' => 'Expense heading', 'why' => 'Why',
        'to' => 'Where it went', 'left_on' => 'Taken out on', 'came_on' => 'Came on', 'fee' => 'Fee within it', 'got' => 'Taka that came', 'fee_taka' => 'Fee taken in taka', 'tax' => 'Tax the bank took', 'certificate_no' => 'Certificate number', 'paper_on' => 'Paper received on', 'reference' => 'Reference', 'source' => 'Where you saw it',
    ],
    'write' => [
        'titles' => ['fee' => 'Write a fee', 'bought' => 'Bought from the wallet', 'correction' => 'Compare with the site', 'opening' => 'There at the start'],
        'helps' => ['fee' => 'Connects, membership, or a fee taken later. Choose the project if it was for one.', 'bought' => 'Domain, hosting, software or anything else paid with the money of the wallet.', 'correction' => 'Write what the site shows today. What is less or more is booked to gains and losses on rates, with your reason.', 'opening' => 'What stood there on the day you began with this software.'],
        'amounts' => ['fee' => 'How much was taken', 'bought' => 'What it cost', 'correction' => 'What is really there today', 'opening' => 'How much there was'],
        'rate_help' => 'Last rate written: :rate, :day', 'rate_more' => 'A rate is needed when there is more and the books hold nothing.', 'books_say' => 'The books say :amount', 'save' => 'Save',
    ],
    'withdraw' => [
        'title' => 'Take money out of the wallet', 'list' => 'Money taken out', 'none' => 'No money taken out is written down yet.', 'to_wallet' => 'Wallet: :wallet', 'amount' => 'All that left the wallet', 'fee_help' => 'In the money of the wallet, part of the sum above. Empty if none was taken.', 'free' => ':amount may be taken out',
        'arrived' => 'The money has come', 'arrived_help' => 'Take the tick away if it has not come yet: it is kept as on the way and you write the rest later.', 'got_help' => 'What reached the account in taka, from the paper of the bank.', 'only_account' => 'Leave the sums in taka empty when it went to another wallet of your own.', 'tax_help' => 'What the bank took, from its paper. The software works out no tax; keep the certificate and ask a tax adviser.',
        'paper' => 'I have the paper of the bank', 'sure' => 'Yes, the sums are right', 'save' => 'Save', 'arrive' => 'The money came', 'left' => 'Left', 'sent' => 'After the fee', 'got' => 'Came', 'fee' => 'Fee', 'tax' => 'Tax', 'rate' => 'Rate received', 'booked' => 'Stood in the books at', 'papers' => 'Paper of the bank', 'paper_missing' => 'Paper not received', 'paper_got' => 'Paper received',
        'only_missing' => 'Only those without a paper', 'all' => 'Show all', 'cancel_way' => 'Cancel', 'cancel_way_help' => 'It never went, or was written by mistake.', 'take_back' => 'Take this entry back', 'take_back_help' => 'The money stands in the wallet again and is taken off the account. Then write it again as it was.', 'voucher' => 'Voucher', 'by' => 'Written by :name',
    ],
    'move_back' => ['title' => 'Take back', 'help' => 'If it was written by mistake, take it back with a reason and write it again.'],
    'fees' => [
        'by' => 'By', 'bys' => ['wallet' => 'Marketplace and wallet', 'month' => 'Month', 'project' => 'Project'],
        'columns' => ['wallet' => 'Marketplace or wallet', 'month' => 'Month', 'project' => 'Project', 'gross' => 'Paid by clients', 'market' => 'Fee of the marketplace', 'percent' => 'Fee in percent', 'move' => 'Fee of taking out and sending'],
        'none_wallet' => 'Straight to an account', 'none_month' => 'No month', 'none_project' => 'No project',
        'note' => 'All sums are in taka as booked, at the rate of the day. The percent is what was really kept; the software knows no rate of any marketplace.',
    ],
    'rates' => ['title' => 'Rates of the dollar and other money', 'help' => 'Rates you wrote down or used in an entry. The software fetches no rate from outside.', 'new' => 'Write a rate down', 'all' => 'All currencies', 'none' => 'No rate is written down yet.', 'from' => ['typed' => 'Typed', 'invoice' => 'Invoice', 'receipt' => 'Money received', 'withdrawal' => 'Money taken out'], 'remove' => 'Remove', 'source_help' => 'For example the website of the bank', 'same_day' => 'Another rate for the same day replaces the first.'],
    'done' => ['opened' => 'The wallet is written down.', 'changed' => 'Changed.', 'closed' => 'The wallet is closed.', 'reopened' => 'The wallet is in use again.', 'written' => 'Written down.', 'agrees' => 'It agrees with the books; nothing had to be written.', 'reversed' => 'Taken back.', 'sent' => 'Written down: the money is on the way. Write here when it comes.', 'arrived' => 'Written down.', 'papers' => 'The paper is noted.', 'rate' => 'The rate is written down.', 'rate_removed' => 'The rate is removed.'],
    'errors' => [
        'amount' => 'Write a sum above zero.', 'form' => 'Please open the form again and try once more.', 'wallet' => 'This wallet cannot be used here.', 'currency' => 'Choose the currency.', 'rate' => 'Write the rate: taka for one unit.',
        'below_zero' => ':wallet does not hold so much on :day. :free may be taken out.', 'later_first' => 'This day does not fit the later entries of :wallet. Write it with :day or a later day, or take the later entries back first.', 'later_needs' => 'Money that left :wallet later needs this money. Take the later entries back first.',
        'closed' => ':wallet is closed. Use it again first.', 'not_empty' => ':wallet still holds money, or some is on the way. It can be closed when it is empty.', 'same_name' => 'There is a wallet :wallet already.', 'opening_twice' => 'What stood in :wallet at the start is written already. Take that back to change it.', 'heading' => 'Choose an expense heading.', 'project' => 'The project was not found.',
        'fee_bigger' => 'The fee has to be less than the whole sum.', 'to' => 'Choose where the money went.', 'other_currency' => ':wallet holds another currency. Money can go to a wallet of the same currency.', 'not_on_way' => 'It is no longer on the way.', 'arrived_already' => 'It is written as arrived. Take that entry back first.', 'before_left' => 'It was taken out on :day and cannot come before that.', 'got' => 'Write how much taka reached the account.',
        'far_off' => 'The rate comes to :rate, but in the books it stood at :stood. Look at the sums again; if they are right, say yes below.', 'sides' => 'The two sides are not the same sum.',
    ],
    'audit' => [
        'wallet_opened' => 'New wallet: :wallet', 'wallet_changed' => 'Wallet changed: :wallet', 'wallet_closed' => 'Wallet closed: :wallet', 'wallet_reopened' => 'Wallet in use again: :wallet',
        'withdrawal_sent' => 'Money taken out of :wallet', 'withdrawal_cancelled' => 'Money on the way from :wallet cancelled', 'withdrawal_paper' => 'Paper received for money taken out of :wallet', 'withdrawal_paper_missing' => 'Day of the paper removed for money taken out of :wallet', 'rate' => 'Rate of :currency written down, :day', 'rate_removed' => 'Rate of :currency removed, :day',
    ],
];
