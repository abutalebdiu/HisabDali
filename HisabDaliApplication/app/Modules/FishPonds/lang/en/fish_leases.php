<?php

// M85.01 Leases of ponds. Added by hand (batch 47).

return [
    'title' => 'Leases of ponds',
    'help' => 'From whom, for how long, how much a year, what has been paid and what is left.',
    'new' => 'New lease',
    'none' => 'No lease has been written. If all ponds are your own, you do not need this page.',
    'running' => 'Running',
    'ended' => 'Ended leases',
    'without' => 'These ponds are marked as leased, but no terms are written:',
    'from_to' => ':from to :to',
    'from_open' => 'From :from, no last day',
    'states' => ['running' => 'Running', 'ending' => 'Ends soon', 'ended' => 'Term is over', 'returned' => 'Given back', 'renewed' => 'Renewed', 'cancelled' => 'Cancelled'],
    'fields' => [
        'ponds' => 'Which ponds', 'party_id' => 'Owner of the pond', 'party_name' => 'Not on the list? Write the name', 'from_on' => 'From', 'to_on' => 'Until', 'freq' => 'How often', 'timing' => 'When it has to be paid', 'amount' => 'How much each time', 'first_due_on' => 'First payment that belongs to these books', 'remind_days' => 'Remind so many days before', 'note' => 'Note',
        'day' => 'Date', 'due' => 'For which date', 'pay' => 'Paid now or owed', 'payment_account_id' => 'Paid from', 'on' => 'Given back on', 'reason' => 'Reason', 'close' => 'Take the ponds off the list too',
    ],
    'form' => [
        'which' => 'Which ponds, whose', 'money' => 'Term and money', 'more' => 'More (can be left empty)',
        'share' => 'For several ponds the money is shared by size, exact to the last poisha.',
        'amount' => 'The money of one payment for all ponds, for example of one year when it is paid once a year.',
        'first_due' => 'Left empty, it begins with the first payment. If earlier ones are paid already, give the date of the next one.',
        'to' => 'Leave it empty if it is not fixed.',
        'no_ponds' => 'There is no pond to write a lease for. Add a pond first.',
        'only_note' => 'Money has been written for this lease, so only the note and the reminder can be changed now. Renew it for another sum or term.',
    ],
    'renew' => ['title' => 'Renew the lease', 'help' => 'Write the new term and sum. What was left of the earlier term stays on the page of the earlier lease.', 'button' => 'Renew'],
    'show' => [
        'owner' => 'Owner', 'every' => 'Payment', 'dues' => 'Payments', 'due_on' => 'Date', 'due' => 'To be paid', 'written' => 'Written', 'left' => 'Left', 'years' => 'By year', 'year' => 'Year', 'all_paid' => 'Nothing is left to pay now.', 'late' => 'Late', 'shares' => 'Part of each pond',
        'papers' => 'Money written', 'no_papers' => 'No money has been written yet.', 'paid_now' => 'Paid', 'paid_due' => 'Written as owed to the owner', 'for' => 'For :day', 'outside' => 'Outside the dates',
        'owed' => 'In all the owner is owed :sum now (lease and other dues).', 'pay_owed' => 'Pay from what is owed', 'before' => 'Earlier lease', 'after' => 'New lease', 'ended_on' => 'Ended on :day',
    ],
    'pay' => ['amount' => 'How much', 'title' => 'Money for the lease', 'button' => 'Write it', 'pays' => ['now' => 'I paid it', 'due' => 'Not paid, it is owed'], 'outside' => 'Outside the dates (settling)', 'part' => 'If you paid a part, write that part. The rest stays open on this page.'],
    'do' => ['edit' => 'Change', 'renew' => 'Renew', 'return' => 'Ponds given back', 'return_help' => 'Payments after this date do not count any more. What is left from before stays on this page.', 'cancel' => 'This lease was written by mistake', 'cancel_help' => 'Only a lease without any money can be cancelled.', 'back' => 'Wrong, take it back'],
    'done' => ['new' => 'The lease was written.', 'updated' => 'The lease was changed.', 'renewed' => 'The lease was renewed.', 'paid' => ':sum was written.', 'taken_back' => 'The entry was taken back; the payment is open again.', 'returned' => 'The lease has ended.', 'cancelled' => 'The lease was cancelled.'],
    'schedule' => 'Lease of ponds: :ponds',
    'voucher' => 'Lease of ponds: :ponds :day',
    'closed' => 'Lease over, pond given back',
    'news' => ['title' => 'The lease of a pond ends soon', 'body' => ':ponds: the lease runs until :date. Decide whether to renew it or give the pond back.'],
    'audit' => ['created' => 'Lease of ponds written: :ponds', 'renewed' => 'Lease of ponds renewed: :ponds', 'updated' => 'Lease of ponds changed: :ponds', 'returned' => 'Lease over, given back: :ponds', 'cancelled' => 'Lease written by mistake cancelled: :ponds', 'party' => 'Owner of a pond added: :name'],
];
