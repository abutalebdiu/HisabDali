<?php

// M49.02 Savings of the members of an association. Added by hand (batch 30).
return [
    'title' => 'Savings of members',
    'nav' => ['index' => 'Take savings', 'dues' => 'Not come yet', 'sheets' => 'What was taken', 'backs' => 'Paid back', 'rates' => 'Rates and rules', 'report' => 'Report'],
    'sub' => ['rates' => 'Who saves how much', 'holiday' => 'Holidays', 'old' => 'Earlier savings', 'settings' => 'Fine and rules'],
    'series' => ['main' => 'Savings', 'second' => 'Second savings'],
    'rate' => ['weekly' => ':sum every week', 'monthly' => ':sum every month', 'yearly' => ':sum every year'],
    'no_rate' => 'No rate set yet', 'all_groups' => 'Everybody', 'no_group' => 'In no group', 'search' => 'Name or member number', 'undone' => 'Taken back',
    'licence' => 'Taking savings from members may need a registration or a licence (Cooperative Societies Act 2001, Microcredit Regulatory Authority Act 2006). Ask a lawyer what your society needs. HisabDali only keeps the accounts and holds nobody\'s money.',
    'profit_later' => 'There is no rate of profit set beforehand on savings. When a closed year has a profit, it can be shared among the members on the page "Profit sharing".',
    'state' => ['owed' => ':sum has not come yet, since :date', 'ahead' => 'Paid until :date', 'clear' => 'All paid'],
    'sheet' => [
        'title' => 'Take savings', 'help' => 'Tick the sum of who paid in full. Write another sum in the box beside it. Leave who did not come empty. One press at the end makes all receipts.',
        'nobody' => 'There are no members yet.', 'members' => 'Add members', 'came' => 'Savings of :date were written already. Do not write the same money twice.',
        'full_of' => ':name paid :sum in full', 'other' => 'Other sum', 'sum_of' => 'What :name paid', 'fine' => 'Fine (by the rule :sum)', 'why' => 'Reason when the fine is less or left out', 'fine_help' => 'A fine can be changed or left out. If only the fine is paid, write 0 for the savings.',
        'pages' => ':n members on a page. Write this page first, then go to the next one.', 'total' => 'Total (members)', 'counted_help' => 'Count the cash and write it to compare. It may stay empty.', 'counted_yes' => 'Yes, write it with the difference',
    ],
    'sheets' => [
        'title' => 'What was taken', 'one' => 'Savings taken', 'old' => 'Savings from before HisabDali', 'none' => 'Nothing was taken yet.', 'people' => ':n members', 'open' => 'All of that time', 'open_all' => 'See what was taken', 'sums' => 'Savings :saved, fines :fines', 'by' => 'Written by :name',
        'counted' => [-1 => 'Counted :counted, :gap less than written.', 0 => 'Counted :counted, it matches.', 1 => 'Counted :counted, :gap more than written.'],
        'with_fine' => 'With a fine of :sum', 'fine_left' => 'Fine less or left out: :why', 'more' => 'Take more', 'to_member' => 'Back to the member',
    ],
    'dues' => [
        'title' => 'Savings that have not come yet', 'help' => 'Worked out from the rates. It is no debt and stands nowhere in the books.', 'none' => 'The savings of everybody have come.', 'total' => ':sum of :n members has not come yet.', 'since' => 'Since :date, :n times', 'fine' => 'Fine by the rule :sum',
        'words' => 'Words to remind', 'copy_label' => 'You can copy these words and send them', 'text' => ':name, a word from :business: :sum of your savings up to :date has not come yet. Please bring it when it suits you. If you have paid, let us know. Thank you.',
        'sms' => ':business: ৳:sum of your savings has not come yet. If you have paid, let us know.', 'pick' => 'SMS to :name', 'sms_button' => 'Send an SMS to the ticked members', 'sms_off' => 'Sending SMS from here is off.',
        'block' => ['not_agreed' => 'Not written that this member agrees to SMS', 'no_mobile' => 'No mobile for SMS', 'told' => 'Got an SMS today'],
    ],
    'sms' => ['title' => 'Before the SMS go', 'cost' => 'To :n members, it takes :parts SMS. You have :balance SMS.', 'yes' => 'Yes, send to :n members'],
    'member' => [
        'open' => 'Page of the savings', 'page' => 'Page of the member', 'balance' => 'Held by the society', 'former' => 'Not a member any more.', 'take' => 'Paid now', 'zero_help' => 'What is more goes to the next times. Write 0 if only a fine is paid.',
        'rate' => 'Rate of the savings', 'second' => 'Add another kind of savings', 'second_help' => 'For example: Eid savings', 'from_help' => 'The new rate counts from this day. Earlier times keep the old one.', 'opening_help' => 'The sum of earlier times that has not come yet. Leave it empty if there is none.',
        'let_off' => 'This time need not be paid', 'off' => 'The time of :date is let off: :why', 'stop_help' => 'Nothing more is asked for after this day. What is saved stays as it is. If it began on a wrong day, end it on the day before it began and begin again.', 'entries' => 'Taken and paid back', 'none' => 'Nothing is written yet.', 'paper' => 'Account of savings',
    ],
    'back' => ['title' => 'Pay savings back', 'sum' => 'Sum to pay back', 'account' => 'Paid from', 'second' => 'Above :sum, the money is written only after another person approves.', 'yes' => 'Yes, I know and pay it back'],
    'backs' => [
        'title' => 'Savings paid back', 'help' => 'Money given back to members, and what waits for the approval of another person. To write a new one, open the page of the member.', 'none' => 'No savings were paid back yet.', 'state' => ['waiting' => 'Waits for approval', 'paid' => 'Paid', 'refused' => 'Not approved', 'dropped' => 'Withdrawn'],
        'asked' => 'Written by :name', 'answered' => 'Answered by :name', 'there' => 'Now held: :sum.', 'loan' => 'Loan left: :sum.', 'other_login' => 'Another person approves it with an own login.', 'waiting_here' => 'One paying back waits for approval',
    ],
    'rates' => ['title' => 'Who saves how much', 'help' => 'If everybody saves the same, set it once for all. Who has no rate yet is ticked.', 'usual' => 'This is our usual rate, propose it for new members', 'from_help' => 'A weekly rate falls on the day of the week it begins, a monthly one on that day of the month. An earlier rate changes from this day on.', 'all' => 'Tick everybody', 'nobody' => 'Tick nobody', 'one' => 'Own rate'],
    'holiday' => ['title' => 'Weeks or months off', 'help' => 'Write the days on which nothing is collected, for Eid or another holiday. Nobody has to pay for them, and no fine is asked for.', 'from' => 'From', 'until' => 'Until', 'group' => 'Only for this group (empty = everybody)', 'why_help' => 'For example: Eid holidays'],
    'old' => ['title' => 'Write earlier savings', 'help' => 'Write once what each member had saved in the old book before HisabDali. Who has it already is not on this list.', 'day' => 'As of which day', 'day_help' => 'The day before you began to take savings in HisabDali.', 'written' => 'Earlier savings of :n members are written.', 'none' => 'The earlier savings of everybody are written, or there are no members.', 'no_cash' => 'This adds no cash or bank money. Write the money in hand of that day on the page of opening balances.', 'cash_page' => 'Opening balances'],
    'settings' => [
        'title' => 'Fine and rules', 'fine' => 'Fine for coming late', 'fine_help' => 'Write what the society decided. It is only proposed when money is taken; who takes it can change it or leave it out. It is never taken from the savings by itself.', 'kind' => ['none' => 'No fine', 'day' => 'For each late time', 'month' => 'Once a month'],
        'sum' => 'How much', 'after' => 'After how many days', 'most' => 'At most at one time', 'reason' => 'A reason is needed when the fine is less or left out', 'second' => 'Two persons for paying back', 'above' => 'Above this sum another person approves', 'above_help' => 'Empty: no approval. 0: always. The other person needs an own login.',
        'sms' => 'SMS to remind', 'sms_on' => 'Members whose savings have not come can get an SMS', 'sms_help' => 'One takes :parts SMS from those you bought (you have :balance). They never go by themselves: you pick, see the cost and say yes, and only to who agreed.',
    ],
    'report' => ['by' => ['month' => 'By month', 'group' => 'By group', 'member' => 'By member'], 'total' => 'The books hold :sum of savings of all members now.', 'note' => 'What was taken back is not in it. The group is the one a member is in now.'],
    'columns' => ['month' => 'Month', 'group' => 'Group', 'member' => 'Member', 'in' => 'Taken', 'old' => 'Earlier savings', 'out' => 'Paid back', 'net' => 'More in all', 'fine' => 'Fines', 'balance' => 'Held on the last day'],
    'lines' => ['in' => 'Savings', 'old' => 'Earlier savings', 'out' => 'Savings paid back', 'profit' => 'Shared profit into the savings', 'fine' => 'Fine', 'undone' => 'An earlier entry taken back', 'other' => 'Other entry'],
    'papers' => ['thermal80' => 'Small slip', 'a5' => 'A5 paper'],
    'paper' => ['title' => 'Collecting list of savings', 'number' => 'No.', 'name' => 'Name', 'ask' => 'To pay', 'fine' => 'Fine', 'came' => 'Paid', 'sign' => 'Signature', 'nobody' => 'There are no members.', 'total' => ':n members, to pay :sum in all', 'collector' => 'Collector', 'treasurer' => 'Treasurer', 'day' => 'Date', 'what' => 'What', 'in' => 'In', 'out' => 'Out', 'left' => 'Balance', 'none' => 'Nothing is written yet.', 'member' => 'Member'],
    'receipt' => ['title' => 'Receipt of savings', 'member' => 'Member', 'saving' => 'Savings', 'fine' => 'Fine', 'total' => 'Received in all', 'way' => 'Way', 'balance' => 'All savings now', 'by' => 'Money taken by :name', 'undone' => 'Cancelled'],
    'slip' => ['title' => 'Savings paid back', 'to' => 'Member', 'sum' => 'Paid back', 'way' => 'Way', 'note' => 'Note', 'left' => 'Still held', 'got' => 'Received by', 'gave' => 'Given by'],
    'fields' => [
        'day' => 'Date', 'account_id' => 'Where the money went', 'note' => 'Note', 'counted' => 'Cash counted in all', 'fine' => 'Fine', 'why' => 'Reason', 'sum' => 'Sum', 'each' => 'Sum each time', 'freq' => 'How often', 'from' => 'From', 'until' => 'Until', 'opening' => 'Earlier times not come yet (taka)', 'name' => 'Name of the savings',
        'last_day' => 'Last day', 'series' => 'Which savings', 'reason' => 'Reason', 'words' => 'Reason (may stay empty)', 'rows' => 'Money of the members', 'pick' => 'Members', 'fine_paisa' => 'Sum of the fine', 'fine_after' => 'After how many days', 'fine_most_paisa' => 'At most at one time', 'back_approve_paisa' => 'Limit for approval', 'form_key' => 'Form', 'group' => 'Group', 'fine_kind' => 'Kind of fine', 'yes' => 'Yes',
    ],
    'buttons' => [
        'show' => 'Show', 'paper' => 'List on paper', 'take' => 'Write the savings', 'take_one' => 'Money taken', 'receipt' => 'Receipt', 'slip' => 'Receipt', 'undo' => 'A mistake, take it back', 'undo_all' => 'Take all of it back', 'back' => 'Pay savings back', 'pay_back' => 'Paid back', 'print' => 'Print the account', 'start' => 'Begin', 'change' => 'Change the rate', 'let_off' => 'Let off', 'let_off_back' => 'Ask for it again', 'stop' => 'End it',
        'rates' => 'Give this rate to the ticked members', 'holiday' => 'Write the holiday', 'holiday_back' => 'Take back the holiday of these days', 'old' => 'Write the earlier savings', 'approve' => 'Approve, the money is paid', 'refuse' => 'Do not approve', 'drop' => 'Withdraw', 'copy' => 'Copy', 'copied' => 'Copied',
    ],
    'done' => [
        'taken' => ':sum of :n members is written.', 'undone' => 'Taken back, the accounts are as before.', 'rate' => 'The rate of :name is written.', 'rates' => 'The rate of :n members is written.', 'rates_same' => 'Everybody had this rate already, nothing changed.', 'stopped' => 'The rate has ended.', 'let_off' => 'This time need not be paid any more.', 'let_off_back' => 'It is asked for again.',
        'holiday' => 'The holiday is written, :n times need not be paid.', 'holiday_back' => 'The holiday is taken back, :n times are asked for again.', 'old' => 'The earlier savings are written.', 'settings' => 'The rules are saved.', 'back_asked' => 'Written. The money can be paid when another person approves.', 'back_paid' => ':sum paid back to :name is written.', 'back_approved' => 'Approved, the payment is written.', 'back_refused' => 'Written, no money was paid.',
        'sms' => ':n members got an SMS.', 'sms_failed' => ':n did not get it.',
    ],
    'errors' => [
        'form' => 'Open the form again and try once more.', 'nobody_came' => 'Nobody is written as having paid. Tick or write a sum for one member at least.', 'nobody_old' => 'Write the earlier savings of one member at least.', 'nobody' => 'Tick one member at least.', 'not_now' => 'Somebody on the list is not a member any more. Open the page again.', 'not_member' => ':name is not a member now, so no new rate can be set.',
        'sum_max' => ':name: no more than :most can be written at one time.', 'fine_why' => 'The fine of :name is :sum by the rule. Write a reason when it is less or left out.', 'counted_more' => 'Counted :counted, but written :total. There is :gap more. See whether somebody was forgotten.', 'counted_less' => 'Counted :counted, but written :total. There is :gap less. Please check again.',
        'old_there' => 'The earlier savings of :name are written already. To change them, take that entry back and write it again.', 'freq' => 'Choose every week or every month.', 'series_name' => 'Give these savings a name.', 'no_plan' => 'There is no rate to end.', 'no_day' => 'Nothing is due on this day.', 'no_days' => 'Nothing is due in these days that could be let off.', 'no_days_back' => 'No holiday is written in these days.',
        'not_yet_there' => 'On :date :sum was saved. Please check the day.', 'more_than_there' => 'There is not that much. At most :sum can be paid back.', 'loan_open' => ':name still has a loan of :sum.', 'empties' => 'This pays back all savings of :name.', 'waiting_there' => 'One paying back to :name waits for approval already.', 'not_waiting' => 'This was answered already.', 'same_person' => 'Who wrote it cannot approve it. Another person does it with an own login.',
        'undone' => 'All of it was taken back already.', 'spent' => 'Money of these savings was paid back to :name. Take back that payment first.', 'voucher_parts' => 'A voucher of savings needs the member and the same sum on both sides.',
        'sms_off' => 'Sending SMS is off. Switch it on under the rules first.', 'sms_hours' => 'SMS go only between :from and :until o\'clock.', 'sms_nobody' => 'None of the ticked members can get an SMS now.', 'sms_balance' => 'There are not enough SMS. Buy some first.',
    ],
    'audit' => [
        'rate' => 'Rate of savings of :name set', 'rates' => 'Rate of savings of :n members set, from :date', 'stopped' => 'Rate of savings of :name ended', 'let_off' => 'One time let off for :name', 'let_off_back' => 'One time asked for again of :name', 'holiday' => 'Holiday of savings written, :from to :until', 'holiday_back' => 'Holiday of savings taken back, :from to :until',
        'collected' => 'Savings of :n members written, :date', 'old' => 'Earlier savings of :n members written', 'undone' => 'Savings of :name taken back', 'reminded' => 'SMS about savings sent to :n members',
        'back_asked' => 'Approval asked to pay savings back to :name', 'back_paid' => 'Savings paid back to :name', 'back_refused' => 'Paying savings back to :name not approved', 'back_dropped' => 'Paying savings back to :name withdrawn',
    ],
];
