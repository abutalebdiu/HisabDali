<?php

// M54.03 to M54.06 Costs, money, meal rate and the account of a month of a mess. Added by hand (batch 33).

return [
    'heads' => ['5100' => 'Rent', '5110' => 'Electricity, gas and water', '5130' => 'Bazar', '5140' => 'Pay of the cook and cleaner', '5150' => 'Internet', '5160' => 'Repairs', '5290' => 'Other costs'],
    'nav' => ['label' => 'Money pages of the mess', 'costs' => 'Costs', 'money' => 'Money in and back', 'rate' => 'Meal rate and accounts', 'months' => 'Close a month', 'ways' => 'Who pays how much'],
    'before' => 'Month before', 'after' => 'Next month',
    'gets' => 'Gets', 'owes' => 'Owes', 'even' => 'All square',
    'gets_sum' => 'gets :sum', 'owes_sum' => 'owes :sum',
    'months_label' => 'Month',
    'closed_mark' => 'Month closed (:day)',
    'running' => 'so far',

    'fields' => [
        'sum' => 'Amount', 'head' => 'What for', 'day' => 'Date', 'from' => 'Paid from', 'who' => 'Who', 'words' => 'Note', 'photo' => 'Picture of the receipt', 'account' => 'Where', 'member' => 'Member', 'sums' => 'Amounts', 'why' => 'Reason', 'over' => 'Yes',
        'ways' => 'Ways of sharing', 'way' => 'Way of sharing', 'pick' => 'Members', 'month' => 'Month', 'form_key' => 'Form',
    ],

    'costs' => [
        'title' => 'Costs of the mess', 'bazar' => 'Write bazar', 'other' => 'Other cost', 'total' => 'All costs of this month', 'heads' => 'What the money went to', 'who' => 'Who shopped for how much', 'nobody' => 'No name written',
        'list' => 'All costs', 'none' => 'No cost is written for this month yet.', 'print' => 'Print', 'excel' => 'Excel', 'fix' => 'Put right', 'pocket' => ':name paid from the own pocket', 'by' => ':name did the shopping', 'by_other' => ':name paid it', 'receipt' => 'Receipt', 'all' => 'Show all',
        'bills' => 'Bills of this month not paid yet', 'bills_all' => 'Page of regular bills', 'pay' => 'Pay the bill', 'elsewhere' => 'Written on another page',
        'bills_help' => 'Write a bill of every month, like rent or internet, once and you will be reminded in time. When it is paid the cost comes here by itself.', 'paper' => 'Costs of the mess, :month',
    ],
    'form' => [
        'bazar' => 'Write bazar', 'other' => 'Write another cost', 'edit' => 'Put a cost right', 'sum' => 'How much', 'head' => 'What for', 'more_heads' => 'More headings', 'who' => 'Who did the shopping', 'who_other' => 'From whose pocket, or who paid it',
        'turn' => 'It is the turn of :name on this day, so the name is filled in.', 'day' => 'Date', 'from' => 'Paid from', 'pocket' => 'Own pocket', 'pocket_help' => 'When it is paid from the own pocket, the money counts as given by that member.',
        'words' => 'What was bought (can be left empty)', 'words_help' => 'Like: rice 5 kg, eggs 2 dozen, fish', 'photo' => 'Picture of the receipt (can be left out)', 'photo_new' => 'A new picture takes the place of the old one.', 'save' => 'Save', 'save_again' => 'Save and write another',
        'not_plain' => 'This cost was written on another page. Go there to put it right.', 'undo' => 'Take this entry back', 'undo_help' => 'The amount leaves the accounts. Who took it back and when stays written.', 'why' => 'Why',
        'whys' => ['wrong' => 'Written wrong', 'twice' => 'Written twice', 'not_paid' => 'It was not paid', 'other' => 'Another reason'],
    ],
    'money' => [
        'title' => 'Money of members, in and back', 'intro' => 'Who gave how much and when, and who was paid back.', 'give' => 'Take money', 'back' => 'Pay back', 'given' => 'Who gave how much this month', 'given_none' => 'Nobody gave money this month yet.', 'own_cost' => 'Bazar or bill from the own pocket', 'start' => 'Earlier account',
        'list' => 'One by one', 'receipt' => 'Receipt', 'fix' => 'Put right', 'kinds' => ['mess_give' => 'Given', 'mess_back' => 'Paid back', 'mess_own_cost' => 'From the own pocket', 'mess_start' => 'Earlier account', 'mess_share' => 'Part of the costs', 'other' => 'Other entry'],
        'in_hand' => 'The mess has now', 'total' => 'All given', 'total_back' => 'All paid back',
    ],
    'give' => ['title' => 'Take money', 'intro' => 'Write the amount beside the one who gave it. Several members at once are fine.', 'account' => 'Where did you put it', 'save' => 'Save', 'edit' => 'Put money given right', 'left' => 'Left the mess', 'words' => 'Note (can be left empty)'],
    'back' => ['title' => 'Pay back', 'intro' => 'Write here when you pay money back to somebody who gave more than needed.', 'account' => 'Paid from', 'save' => 'Save', 'edit' => 'Put money paid back right', 'over' => 'I pay more than that; it will be taken off later', 'now' => 'Gets :sum so far'],
    'receipt' => ['give' => 'Receipt of money', 'back' => 'Receipt of money paid back', 'from' => 'Given by', 'to' => 'Received by', 'sum' => 'Amount', 'where' => 'Where', 'words' => 'Note', 'member' => 'Member', 'mess' => 'For the mess', 'gone' => 'This entry was taken back.'],

    'ways' => [
        'title' => 'How each cost is shared', 'intro' => 'Choose one way for each cost. Months that are closed do not change.',
        'names' => ['meal' => 'By meals', 'equal' => 'Alike for all', 'seat' => 'By seats', 'rent' => 'By rent of the seat'],
        'help' => ['meal' => 'who eats more meals pays more', 'equal' => 'alike for everybody who was here in the month', 'seat' => 'by the seats somebody holds', 'rent' => 'a seat with more rent carries more'],
        'by_days' => 'Only for the days somebody was here', 'by_days_short' => 'by days', 'out' => 'Who has no part in it', 'out_help' => 'Like somebody who does not use the internet. Nothing of it goes to those you tick.', 'save' => 'Save',
        'fallback' => 'Not every seat has its rent written, so it is shared alike for now. Write the rents on the page of rooms and seats to share it by rent.', 'rooms' => 'Rooms and seats',
        'sms' => 'Accounts can be sent by SMS at the end of a month', 'sms_help' => 'Nothing goes by itself. After closing a month you look and send, and it is paid from the SMS the mess bought.',
        'none' => 'No cost is written yet. At the start bazar is shared by meals, rent by the rents of the seats and everything else alike.',
    ],
    'rate' => [
        'title' => 'Meal rate and accounts', 'rate' => 'Meal rate', 'so_far' => 'Meal rate so far', 'bazar' => 'Cost of meals', 'meals' => 'All meals', 'costs' => 'All costs', 'no_rate' => 'The rate shows when meals are written.', 'how' => ':cost ÷ :meals meals = :rate',
        'rounding' => 'The rate is shown with two decimals. Each part is cut from the whole amount, so all parts together are exactly the costs. Paisa that cannot be divided go one by one to some of the members.',
        'open_days' => 'Meals of :n days are not checked yet, so the rate can change.', 'waiting' => ':months not closed yet. The earlier account here counts the parts of that time as they stand now.', 'nobody' => 'Nobody carries :heads yet. Look at the ways of sharing.',
        'people' => 'Account of each member', 'none' => 'Nobody was in the mess in this month.', 'away' => 'Not here in this month', 'left' => 'here until :day', 'changed' => 'Costs or meals have changed since the month was closed. You see the figures of the day it was closed. Open the month again to work it out anew.', 'close' => 'Close the month', 'see' => 'See the paper',
        'cols' => ['name' => 'Member', 'meals' => 'Meals', 'meal_part' => 'Part of meals', 'share' => 'All parts', 'earlier' => 'Earlier', 'given' => 'Given', 'own_cost' => 'Paid himself', 'back' => 'Paid back', 'other' => 'Other entry', 'balance' => 'Gets / owes', 'gets' => 'Gets', 'owes' => 'Owes'],
        'in_hand' => 'The mess has',
    ],
    'months' => [
        'title' => 'Close a month', 'intro' => 'When a month is closed, the part of each member in the costs is taken off the own account. Then it is settled who gets money and who owes.', 'waiting' => 'Months still open', 'done' => 'Closed months', 'none' => 'No month is closed yet.', 'nothing' => 'There is no month to close.', 'close' => 'Close this month',
        'paper' => 'Accounts of :month', 'hurdles' => 'Look at these first', 'go' => 'Go there', 'anyway' => 'I have seen it, close the month as it is', 'yes' => 'Yes, close the month', 'yes_help' => 'After this the meals, costs and days of joining and leaving of this month cannot be changed. If need be, the last month can be opened again.', 'closed_by' => 'Closed on :day by :name',
        'go_open' => 'Go here to open :month again', 'open' => 'Open the month again', 'open_help' => 'The parts go back. When it is put right, the month has to be closed again.', 'why' => ['cost' => 'A cost is missing or wrong', 'meal' => 'Meals are wrong', 'member' => 'A day of joining or leaving is wrong', 'ways' => 'The way of sharing has to change', 'other' => 'Another reason'],
        'settle' => 'Who gets and who owes', 'settle_help' => 'All money given and all costs until today, the running month so far too. What is not paid goes on into the next month by itself.', 'settled' => 'Everybody is all square.', 'never' => 'There is no way yet to let go a sum that will never come.', 'take' => 'Take money', 'pay' => 'Pay back', 'print' => 'Print', 'excel' => 'Excel', 'send' => 'Send accounts by SMS', 'one' => 'Paper of this member',
    ],
    'hurdles' => [
        'not_over' => 'The month is still running. It can be closed from :day on.', 'locked' => 'The year is closed until :day, so this month cannot be closed. Open the year again first.', 'no_costs' => 'No cost is written for this month, so there is nothing to close.', 'before' => 'Close :months first.', 'after' => 'A later month is closed already: :months. Open it again first, then close the months one after the other, starting with this one.', 'nobody' => 'Nobody carries :heads: there are no meals, seats or members to share it in this month. Change the way of sharing.',
        'open_days' => 'Meals of :n days are not checked yet: day :days. Unchecked meals do not count.', 'bills' => 'Bills of this month not paid yet: :names. Unpaid ones do not count as costs.',
    ],
    'mine' => [
        'title' => 'My account', 'title_one' => 'Account of a member', 'month' => ':month', 'meals' => 'Meals', 'guest' => ':n of them for guests', 'rate' => 'Meal rate', 'parts' => 'Parts of the costs', 'share' => 'All parts', 'earlier' => 'Earlier account', 'given' => 'Money given', 'own_cost' => 'Paid from the own pocket', 'back' => 'Got back', 'other' => 'Other entry', 'balance' => 'Account',
        'bazar' => 'Bazar of this month', 'bazar_help' => 'How much bazar on which day. Add it up and divide it by the meals to check the rate.', 'moves' => 'Money given and got back', 'done' => 'Closed months', 'more' => 'See the whole account', 'copy' => 'Words to send', 'copy_help' => 'Copy the words and send them.', 'none' => 'There is no account in this month.', 'print' => 'Print', 'nobody' => 'This login is not tied to a member of the mess. Tell the manager.', 'so_far' => 'The month is not over yet, so the amount can change.',
        'text' => ':mess, :month: meals :meals, rate :rate, part of the costs :share, given :given. Account: :balance.',
    ],
    'sms' => [
        'title' => 'Send accounts by SMS', 'help' => 'Only those who agreed to SMS get one, each the own account. It is paid from the SMS the mess bought.', 'off' => 'Sending accounts by SMS is off. It can be switched on at "Who pays how much".', 'example' => 'What one of them will read', 'cost' => 'To :count members, :segments SMS in all. You have :balance.', 'not_enough' => 'There are not enough SMS.', 'buy' => 'Buy SMS', 'send' => 'Yes, send', 'nobody' => 'There is nobody to send to.', 'look' => 'Have a look', 'closed_hours' => 'SMS can be sent from :from in the morning until :until in the evening.',
        'blocks' => ['not_agreed' => 'Has not agreed to SMS', 'no_mobile' => 'No mobile number', 'told' => 'Got the SMS of this month'],
        'text' => ':mess :month: meals :meals, rate :rate, :balance.', 'text_no_rate' => ':mess :month: :balance.', 'gets' => 'you get :sum', 'owes' => 'you owe :sum', 'even' => 'all square', 'hidden' => 'Account of a member, not for you to see',
    ],
    'notice' => ['title' => 'The account of the month is ready', 'body' => 'A month of the mess has been closed. Have a look at your own account.'],

    'done' => ['cost' => ':sum saved.', 'corrected' => 'Put right.', 'undone' => 'Taken back.', 'give' => 'Money of :n members saved, :sum in all.', 'back' => ':sum paid back to :name saved.', 'ways' => 'Ways of sharing saved.', 'closed' => ':month is closed.', 'opened' => ':month is open again.', 'sms' => 'SMS sent to :n members.', 'sms_failed' => ':n did not go.', 'sms_empty' => 'The SMS ran out, not everybody got one.'],
    'errors' => [
        'closed' => ':month is closed. Open the month again before you change it.', 'hurdle' => ':text', 'anyway' => ':text Tick the box below to close it as it is.', 'moved' => 'Costs or meals changed after you looked. Please look at the accounts once more.', 'only_last' => 'Only the month that was closed last can be opened again.', 'locked' => 'The books are locked until :day, so this month cannot be opened.',
        'way' => 'Choose a way of sharing.', 'share_stays' => 'These are the parts of a closed month. Open the month again on the page "Close a month" to change them.', 'nobody_gave' => 'Write an amount beside at least one member.', 'over' => ':name gets :sum now. Tick the box below to pay more than that.', 'place' => 'Choose where the money is put or paid from.', 'not_yours' => 'You cannot change this entry.',
        'head' => 'Choose what it was for.', 'whose_pocket' => 'Choose whose pocket it came from.', 'sms_off' => 'Sending accounts by SMS is off.', 'sms_hours' => 'It is not the time to send SMS now.', 'sms_nobody' => 'There is nobody to send to.', 'sms_balance' => 'There are not enough SMS. Buy SMS first.', 'photo' => 'The picture could not be used. Give a JPG, PNG or WebP picture.',
    ],
    'reasons' => ['corrected' => 'Put right after a mistake', 'start' => 'Earlier account put right', 'opened' => 'The month was opened again', 'wrong' => 'It was written wrong', 'twice' => 'It was written twice', 'not_paid' => 'It was not paid', 'other' => 'Taken back for another reason'],
    'audit' => ['closed' => 'Month of the mess closed: :month', 'opened' => 'Month of the mess opened again: :month', 'sms' => 'Accounts of the month sent by SMS: :n members', 'exported' => 'Accounts of the mess exported (:format)', 'ways' => 'Ways of sharing costs changed'],
];
