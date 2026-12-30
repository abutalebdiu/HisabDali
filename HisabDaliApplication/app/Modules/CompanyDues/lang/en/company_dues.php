<?php

/** Dues, terms and targets of companies (M60.03). Added by hand (batch 36). */
return [
    'title' => 'Accounts of companies',
    'singular' => 'Company',
    'add' => 'Add a company',
    'none' => 'No company is written yet. Add those you buy feed or medicine from, and within how many days you pay.',
    'others' => 'You owe these too, but they are not on the list of companies:',
    'owed' => 'Owed now', 'late' => 'Of it late', 'next' => 'To pay next', 'next_line' => ':sum by :day', 'no_days' => 'It is not written in how many days you pay',
    'even' => 'Nothing is owed', 'they_owe' => 'The company owes you :sum', 'they_owe_help' => 'This came from goods given back or too much paid. It comes off the next purchase by itself.',
    'other' => 'Owed beside purchases: :sum', 'other_help' => 'What was owed from before, or other costs; no last day is taken for it.', 'total' => 'Total', 'now' => 'Now', 'in_days' => 'Within :n days of buying',
    'over_limit' => 'You owe more than the :sum the company gives on credit.',
    'open' => ['title' => 'Purchases still to pay', 'none' => 'No purchase is left to pay.', 'last' => 'Last day :day', 'late' => ':n days late', 'today' => 'Last day is today', 'left' => ':n days left', 'of' => 'of :total', 'help' => 'The oldest purchase is taken as paid first.'],
    'terms' => 'What was agreed',
    'buttons' => ['buy' => 'Goods came in', 'pay' => 'Pay', 'bonus' => 'Commission received', 'target' => 'Write a target'],
    'history' => 'Everything day by day', 'history_help' => 'What was written by mistake and taken back is not here.', 'nothing_yet' => 'Nothing is written yet. Press "Goods came in" when goods come.', 'show_all' => 'Show all', 'at_once' => ':sum, settled at once', 'left_we' => 'Owed :sum', 'left_they' => 'They owe :sum', 'other_entry' => 'From before, or another entry',
    'removed' => 'Taken off the list. Purchases and money stay as they were.', 'take_off' => 'Take off this list', 'take_off_help' => 'Only the terms go; purchases, dues, targets and commission stay.',
    'fields' => ['party_name' => 'Name of the company (if new)', 'party_id' => 'Or choose one that is there', 'party_only' => 'Choose the company', 'pays_in_days' => 'Within how many days of buying you pay', 'credit_limit' => 'Gives credit up to', 'officer' => 'Name of their officer', 'agreed' => 'What was agreed', 'note' => 'Note'],
    'help' => ['pays_in_days' => 'Such as 30. The last day of each purchase comes from this.', 'officer' => 'Only the name; keep a mobile number on the page of the party.', 'agreed' => 'Such as commission at the end of the month, or whether they take back expired goods'],
    'target' => [
        'title' => 'Targets', 'none' => 'No target is written.', 'new' => 'New target', 'edit' => 'Change the target', 'saved' => 'The target is saved', 'removed' => 'The target is deleted', 'remove' => 'Delete the target',
        'reached' => 'Reached :sum', 'of' => 'of :sum', 'left' => ':sum still needed', 'days' => ':n days left', 'a_day' => 'buy :sum a day on average', 'done' => 'The target is reached', 'over' => 'Time is over', 'coming' => 'Not started yet',
        'uncounted' => ['kg' => 'These could not be counted in kilos:', 'bags' => 'These could not be counted in bags:'], 'counted' => 'Purchases of these days less returns. In money it is the price of the goods after discount, without carriage and VAT.',
        'maybe' => 'If the target is reached, what you bought so far might bring :sum. It is yours only when the company gives it.', 'given' => 'Commission received for this target: :sum', 'got' => 'Commission received',
        'amounts' => ['kg' => ':n kg', 'bags' => ':n bags'], 'percent' => ':n%', 'from_to' => ':from to :to',
        'spans' => ['month' => 'This month', 'next_month' => 'Next month', 'quarter' => 'This quarter', 'year' => 'This year', 'own' => 'Choose the days'],
        'measures' => ['money' => 'In money', 'kg' => 'In kilos', 'bags' => 'In bags'],
        'fields' => ['span' => 'For which time', 'from_on' => 'From', 'to_on' => 'To', 'measure' => 'Measured', 'target' => 'How much to buy', 'reward' => 'What they give for it (in your words)', 'reward_percent' => 'Commission in percent', 'reward_rate' => 'Or taka for a kilo or bag'],
        'help' => ['reward' => 'Such as 2% at the end of the month, or a fridge', 'reward_percent' => 'Leave it empty if you do not know', 'own' => 'The days are needed only with "Choose the days".'],
    ],
    'bonus' => [
        'title' => 'Commission and bonus', 'new' => 'Commission received', 'help' => 'Write what the company took off your dues and what it gave in money, each in its own box. One may stay empty.', 'saved' => 'The commission is written', 'undone' => 'The commission is taken back', 'undo' => 'Take back', 'reason' => 'Why you take it back', 'none' => 'No commission is written yet.',
        'against' => 'Off what is owed', 'cash' => 'In money', 'most' => 'You owe :sum now; no more than that can be taken off.', 'nothing_owed' => 'Nothing is owed now, so there is nothing to take it off.', 'ask_income' => 'Writing commission received in money needs the right to record income.',
        'fields' => ['done_on' => 'On which day', 'against' => 'Taken off what you owe', 'cash' => 'Given in money', 'account_id' => 'Where the money went', 'company_target_id' => 'For which target', 'note' => 'Note'],
    ],
    'columns' => ['company' => 'Company', 'terms' => 'Time to pay', 'owed' => 'Owed', 'late' => 'Late', 'next_on' => 'Next day', 'next_sum' => 'To pay that day', 'they_owe' => 'Company owes', 'day' => 'Day', 'what' => 'What', 'said' => 'Details', 'number' => 'Number', 'more' => 'More owed', 'less' => 'Less owed', 'left' => 'Left to pay'],
    'notice' => ['title' => 'A day to pay a company is near', 'body' => 'Purchases with their last day to pay on :day: :n.'],
    // Batch 46 (M83): what a pharmacy reads instead (FeedGoods\Support\ShopWords).
    'pharmacy' => ['none' => 'No company or distributor is written yet. Add who you buy medicine from, and in how many days they have to be paid.'],
    'audit' => ['created' => ':name was added to the companies', 'updated' => ':name: the terms were changed', 'deleted' => ':name was taken off the companies', 'target_created' => ':name: a target was written', 'target_updated' => ':name: a target was changed', 'target_deleted' => ':name: a target was deleted'],
    'errors' => [
        'party' => 'Choose the company',
        'total' => 'The sums on both sides must be the same',
        'already' => ':name is on the list already.', 'nothing' => 'Write how much commission you received.', 'over_owed' => 'No more than :left can be taken off what is owed. Write what came in money in the other box.', 'account' => 'Choose where the money went.',
        'target_has_bonus' => 'A commission is written for this target. Take the commission back first.', 'too_long' => 'A target cannot be longer than :n days.', 'one_reward' => 'Write either the percent or the taka for a kilo or bag.', 'rate_money' => 'Write a percent for a target in money.',
    ],
];
