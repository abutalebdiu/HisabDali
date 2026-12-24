<?php

// M50.02 Service charge of flats, dues, fines and receipts: words in English. Added by hand (batch 31).

return [
    'title' => 'Service charge',
    'help' => 'What each flat pays a month, what came and what is owed. Money that is taken pays the oldest due first.',
    'kinds' => ['charge' => 'Service charge', 'reserve' => 'Reserve fund', 'extra' => 'Other dues', 'fine' => 'Fine'],
    'nav' => ['index' => 'At a glance', 'sheet' => 'Take money', 'dues' => 'Owed', 'bills' => 'Bills of a month', 'levies' => 'Single dues', 'receipts' => 'Receipts', 'rates' => 'Set the charge', 'report' => 'Report', 'settings' => 'Settings'],
    'fields' => [
        'sum' => 'Sum', 'fine' => 'Fine', 'why' => 'Reason', 'day' => 'Day', 'account_id' => 'Paid into', 'party_id' => 'Who paid', 'only' => 'What it is for', 'note' => 'Note', 'month' => 'From which month', 'way' => 'How it is worked out', 'charge' => 'Sum a month', 'rate' => 'For a square foot a month',
        'reserve' => 'Also into the reserve fund, a month', 'pick' => 'Which flats', 'title' => 'What for', 'fund_id' => 'Into which fund', 'opening' => 'Owed from before', 'left' => 'What has to be paid', 'reason' => 'Reason', 'rows' => 'Flats', 'last_day' => 'By which day of the month', 'fine_sum' => 'Fine for each month', 'fine_most' => 'Most for one payment', 'bill_words' => 'Words under a bill', 'per' => 'Bills on a page', 'form_key' => 'Form', 'bill_month' => 'Bills of which month',
    ],
    'accountant' => 'Ask your accountant whether VAT or another tax counts for the service charge.',
    'all_flats' => 'All flats',
    'none_yet' => 'Write the flats first.',
    'to_flats' => 'Page of the flats',
    'no_charge' => 'No charge set',
    'a_month' => ':sum a month',
    'with_reserve' => 'and :sum into the reserve fund',
    'opening' => 'Owed from before',
    'buttons' => ['take' => 'Take money', 'sheet' => 'Money of many flats at once', 'rates' => 'Set the charge', 'levy' => 'Ask for a single due', 'bills' => 'Print bills', 'print' => 'Print', 'excel' => 'Excel', 'copy' => 'Copy the words', 'copied' => 'Copied', 'show' => 'Show', 'undo' => 'It was a mistake, take it back', 'receipt' => 'Receipt'],
    'state' => ['owed' => 'owes :sum, since :date', 'ahead' => 'paid ahead until :date', 'ahead_sum' => ':sum ahead', 'clear' => 'all paid'],
    'index' => [
        'came' => 'Taken in :month', 'came_none' => 'Nothing was taken this month yet.', 'owed' => 'Owed in all', 'owed_n' => 'by :n flats', 'flats' => 'By flat',
        'without' => ':n flats have no charge set yet.',
    ],
    'flat' => [
        'title' => ':flat: account', 'asks' => 'What is asked for now', 'open' => 'What is owed', 'none_open' => 'Nothing is owed.', 'total' => 'Owed in all', 'rate' => 'Monthly charge', 'from' => 'since :date', 'until' => 'until :date',
        'came' => 'What was paid', 'none_came' => 'Nothing was paid yet.', 'let_off' => 'Let off', 'let_off_help' => 'Write 0 to let off all of it. To let off a part, write what still has to be paid.',
        'offs' => 'What was let off', 'off_all' => ':sum let off', 'off_part' => ':left of :sum has to be paid', 'off_back' => 'Take it back',
        'opening_title' => 'Owed from before HisabDali', 'opening_help' => 'Write what was owed from before. 0 when nothing was.', 'opening_none' => 'Set the monthly charge of this flat first; then what was owed before can be written.',
        'stays' => 'What is owed belongs to the flat. A new owner or tenant does not change it.',
    ],
    'take' => [
        'title' => ':flat: take money', 'owes' => 'Owes :sum now', 'nothing' => 'Nothing is owed now. Money taken counts for the months to come.', 'next' => 'Next charge :sum, :date', 'sum_help' => 'What is more is paid ahead for the months to come.',
        'fine_help' => ':sum by the rule. To leave it out, clear it or write 0 with a reason; it is not asked for again.', 'only' => ['all' => 'The oldest due first', 'charge' => 'Service charge only', 'reserve' => 'Reserve fund only', 'extra' => 'Other dues only'],
        'no_party' => 'No owner is written. The money can be taken; the receipt then shows the flat only.', 'button' => 'Take the money', 'more' => 'More (what it is for, note)',
    ],
    'sheet' => [
        'title' => 'Money of many flats at once', 'help' => 'Tick or write a sum only for who has paid. An empty box means not paid yet.', 'full_of' => ':flat: :sum', 'sum_of' => ':flat: another sum', 'other' => 'Other sum', 'fine' => 'Fine (:sum)', 'total' => 'Total', 'button' => 'Take all of it',
    ],
    'receipts' => ['title' => 'Receipts', 'none' => 'No money was taken yet.', 'undone' => 'Taken back', 'part_undone' => 'Partly taken back', 'by' => 'Written by :name', 'open' => 'Show the receipt'],
    'receipt' => [
        'title' => 'Receipt', 'flat' => 'Flat', 'party' => 'Paid by', 'total' => 'Total', 'way' => 'Paid into', 'owed' => 'Still owed', 'ahead' => 'Paid ahead', 'undone' => 'Taken back', 'by' => 'Written by :name', 'copy' => 'Words for WhatsApp or SMS',
        'text' => ":business\nFlat :flat\n:sum received on :date.\n:parts\n:after\nThank you.", 'text_owed' => 'Still owed: :sum.', 'text_ahead' => 'Paid ahead: :sum.', 'text_clear' => 'Nothing is owed.',
    ],
    'papers' => ['thermal80' => 'Small slip', 'a5' => 'A5'],
    'rates' => [
        'title' => 'Set the monthly charge', 'help' => 'Set what each flat pays, and from which month. The months before keep the old charge.', 'ways' => ['equal' => 'The same for every flat', 'size' => 'By size (for each square foot)', 'own' => 'A sum of its own for each flat'],
        'own_help' => 'For own sums, write one beside each flat in the list below.', 'reserve_help' => 'Leave it empty when nothing extra goes into the reserve fund. 0 ends it from that month.', 'zero' => 'A charge of 0 means that nothing is asked for from that month on.', 'now' => 'now :sum', 'no_size' => 'no size written', 'own_of' => ':flat: sum a month', 'button' => 'Set it',
    ],
    'levies' => [
        'title' => 'Single dues', 'help' => 'Repair of the lift, water, generator, community hall: what is asked for once.', 'new' => 'A new single due', 'none' => 'No single due was asked for yet.', 'title_help' => 'For example repair of the lift', 'suggest' => ['Repair of the lift', 'Water', 'Oil for the generator', 'Community hall', 'Repair of the roof'],
        'ways' => ['equal' => 'The same for every flat', 'size' => 'By size (for each square foot)', 'own' => 'A sum of its own for each flat'], 'charge' => 'Sum for a flat', 'rate' => 'Sum for a square foot', 'day_help' => 'It is owed from this day on.', 'fund_help' => 'With a fund, what is paid for this goes straight into it.',
        'asked' => 'Asked for', 'came' => 'Came', 'left' => 'Owed', 'open' => ':n flats have not paid yet', 'done' => 'Everybody has paid', 'off' => 'let off', 'cancel' => 'Written by mistake, take it back', 'cancel_help' => 'Not possible once somebody has paid. Let off what is left then.', 'button' => 'Ask for it',
    ],
    'dues' => [
        'title' => 'Which flat owes how much', 'help' => 'What is owed belongs to the flat. Beside it stands who pays for it.', 'none' => 'No flat owes anything.', 'total' => ':n flats owe :sum in all', 'since' => 'since :date', 'months' => ':n months', 'fine' => 'a fine of :sum is possible', 'words' => 'Words for a reminder',
        'text' => "Dear member, flat :flat has :sum open up to :date. We would be glad if it could be paid when it suits you. If it is paid by now, thank you.\n:business", 'ages' => ['new' => 'Of this month', 'one' => '1 to 3 months', 'more' => 'More than 3 months'],
        'columns' => ['flat' => 'Flat', 'name' => 'Who pays', 'since' => 'Since', 'months' => 'Months', 'charge' => 'Service charge', 'reserve' => 'Reserve fund', 'extra' => 'Other dues', 'owed' => 'Owed in all'],
        'private' => 'Who owes what is a matter of the association. Ask the committee before it goes on the board.',
    ],
    'bills' => [
        'title' => 'Bills of a month', 'help' => 'Choose a month and print the bills of all flats in one go. A bill is only a paper: nothing is written in the books.', 'per' => ['1' => '1 on a page', '2' => '2 on a page', '4' => '4 on a page'], 'only_owing' => 'Only flats with something to pay', 'paper' => 'Bill of :month', 'flat' => 'Flat', 'to' => 'Name', 'size' => 'Size', 'before' => 'Owed from before', 'paid' => 'Paid already', 'fine' => 'Fine', 'total' => 'To pay in all', 'last' => 'Last day to pay', 'nothing' => 'Nothing to pay. Thank you.', 'made' => 'Made on :date. Money paid after that is not in it.', 'none' => 'There is no bill to print for this month.',
    ],
    'settings' => [
        'title' => 'Settings of the service charge', 'last' => 'Last day to pay', 'last_help' => 'It stands on the bill. Empty means the end of the month.', 'fine' => 'Fine', 'fine_help' => 'There is no fine at the start. Write one when a meeting of the association has agreed on it. It is asked for once for each month whose charge is still open after the last day, and can be left out when the money is taken.',
    ],
    'report' => ['no_flat' => 'Written without a flat', 'by' => ['month' => 'By month', 'flat' => 'By flat', 'kind' => 'By kind'], 'note' => 'What was taken back is not in it. The sums are read from the books.'],
    'columns' => ['month' => 'Month', 'flat' => 'Flat', 'kind' => 'What for', 'charge' => 'Service charge', 'reserve' => 'Reserve fund', 'extra' => 'Other dues', 'fine' => 'Fine', 'total' => 'Total', 'owed' => 'Owed now'],
    'done' => ['taken_one' => ':sum taken from :flat.', 'taken' => ':sum taken from :n flats.', 'undone' => 'The receipt is taken back; what is owed is as before.', 'rates' => 'The charge of :n flats is set.', 'rates_same' => 'The charge is the same as before, nothing changed.', 'levy' => 'The single due is asked for.', 'levy_cancelled' => 'The single due is taken back.', 'let_off' => 'Written as let off.', 'let_off_back' => 'It has to be paid after all.', 'opening' => 'What was owed from before is written.', 'settings' => 'The settings are saved.'],
    'errors' => [
        'nobody' => 'Choose at least one flat and write a sum.', 'nobody_came' => 'Write the sum of at least one flat.', 'not_flat' => 'This flat is not in the list any more. Open the page again.', 'sum_max' => ':flat: the sum can be at most :most.', 'no_size' => 'No size is written for: :flats. Write it first, or leave the flat out.',
        'month_before' => 'The charge of :flat is written from :month on. It cannot be changed from an earlier month.', 'no_charge' => 'Set the monthly charge of :flat first.', 'no_day' => 'This month or due is not there any more. Open the page again.', 'off_already' => 'This was let off already.', 'left' => 'What has to be paid must be less than :sum.', 'part_again' => 'A part of this was let off already. Take that back and write it anew.', 'why' => 'Write the reason.',
        'title' => 'Write what it is for.', 'fund' => 'This fund cannot be found. Choose another one.', 'levy_paid' => 'These flats have paid or were let off: :flats. So it was not taken back.', 'day_later' => 'Money cannot be taken on a day after today.', 'over' => ':flat: that is :sum more than is owed of this kind. Choose "The oldest due first", or take less.', 'party' => 'Choose who paid from the list.', 'undone' => 'This receipt was taken back already.', 'voucher_parts' => 'The sums of the flat do not add up.', 'charge' => 'Write the sum a month.', 'rate' => 'Write the sum for a square foot.',
    ],
    'audit' => [
        'rates' => 'The charge of :n flats set from :month on', 'opening' => 'What flat :flat owed from before written', 'let_off' => 'A due of flat :flat let off', 'let_off_back' => 'Letting off of flat :flat taken back', 'levy' => '":title" asked of :n flats', 'levy_cancelled' => '":title" taken back for :n flats', 'taken' => 'Money of :n flats taken on :date', 'undone' => 'Receipt of flat :flat of :date taken back', 'dues_left' => 'List of dues taken as Excel',
    ],
    'mark' => 'Receipt of flat :flat',
];
