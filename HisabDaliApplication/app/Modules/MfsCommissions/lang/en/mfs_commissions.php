<?php

/** Commission of an agent (M65.03). Added by hand (batch 39). */
return [
    'title' => 'Commission and earnings',
    'floats' => 'Floats and cash',
    'nav' => ['report' => 'Commission', 'rates' => 'Rates and rules', 'received' => 'Commission that came later'],
    'fields' => ['float_id' => 'Which company', 'account_id' => 'Where it came', 'amount' => 'How much', 'from_on' => 'From which day', 'to_on' => 'Until which day', 'came_on' => 'When it came', 'way' => 'How the commission comes', 'again' => 'Write it anyway', 'sells_recharge' => 'I also sell recharge from this account'],
    'ways' => ['at_once' => 'At once with every transaction', 'later' => 'Later in one sum', 'none' => 'I do not reckon it (or more comes when I buy balance)'],
    'rates' => [
        'intro' => 'Write the rate that your contract with the company says. We propose no rate.',
        'source' => 'By the Bangladesh Mobile Financial Services Regulations, 2022 of Bangladesh Bank (10.1) the rate of an agent\'s commission stands in his contract. Ask the company or a lawyer to be sure.',
        'rounding' => 'Parts of a paisa are dropped for every entry. When you write the total of a day at once it is reckoned on that total, so it can differ by a paisa or two.',
        'none' => 'No rate written', 'ended' => 'No commission', 'thousand' => '৳:rate for a thousand', 'percent' => ':rate%',
        'from' => 'from :day', 'later' => 'has not begun yet', 'old' => 'earlier rate', 'add' => 'Write a rate',
        'no_floats' => 'First add the companies you have a float with.',
        'change' => 'A changed rate does not change the commission of what is written already; only "should have come" in the report follows it. When the company changes its rate, write a new rate from the new day.',
        'zero' => 'When the commission ends on some day, write 0 from that day.',
    ],
    'received' => [
        'title' => 'Write commission that came', 'help' => 'Commission that the company pays later in one sum goes here. What comes at once is written by itself.',
        'into_help' => 'Left empty, it came into the float of that company.', 'days_help' => 'For which days it is.', 'list' => 'Commission that came later', 'for' => 'for :days', 'came' => 'came on :day, :where',
    ],
    'report' => [
        'by_word' => 'Show by', 'by' => ['company' => 'Company', 'kind' => 'Company and work'],
        'cols' => ['n' => 'How many', 'amount' => 'Amount', 'should' => 'Should have come', 'at_once' => 'Came at once', 'later' => 'Came later', 'more' => 'More on recharge', 'came' => 'Came in all', 'missing' => 'Not come yet'],
        'unrated' => 'No rate written',
        'unrated_n' => 'There is no rate for :n of these, so they are not in "should have come".',
        'help' => 'Should have come = by the rates you wrote. Not come yet = that less what came; with a minus in front, so much more came. What came later stands with the days it is for (by the last of them).',
        'more_help' => 'More on recharge = what came on top when you bought balance, and what customers paid on top for a pack.',
        'unasked' => 'How the commission of these companies comes has not been said yet:',
    ],
    'booked' => [
        'title' => 'What came in during this time', 'mfs_entry' => 'At once with transactions', 'mfs_commission' => 'Later in one sum', 'recharge_load' => 'On top when buying balance', 'other' => 'Written elsewhere', 'total' => 'Total',
        'help' => 'This goes by the day the money came, so it can differ from the list above. What was taken back is taken off on the day it was taken back.',
        'costs' => 'What is left after rent, wages and bills of the shop is what you earned. See and write costs', 'costs_words' => 'What is left after rent, wages and bills of the shop is what you earned.',
    ],
    'undo' => ['button' => 'It is wrong', 'sure' => 'Take this back?', 'undone' => 'Taken back', 'reason' => 'It was written wrongly, taken back'],
    'done' => ['rule' => 'Saved', 'received' => 'Commission from :name is written', 'undone' => 'Taken back'],
    'errors' => [
        'float' => 'Pick a company from the list', 'kind' => 'A recharge balance has only a rate for recharge', 'rate_there' => 'There is a rate for this work from this day already. Change that one.',
        'rate_max' => 'This rate looks too high: at most :percent%, or ৳:taka for a thousand. Please look again.',
        'days' => 'The days must run forward, and the money came on the last day or after it', 'account' => 'Pick from the list where it came',
        'again' => 'Commission of this company for these days is written already. If this is other money, tick the box below.',
        'at_once_too' => 'Commission of this company came at once with the transactions of these days already. If this is other money, tick the box below.',
    ],
    'audit' => ['rate_created' => 'Commission rate added: :what', 'rate_updated' => 'Commission rate changed: :what', 'rate_deleted' => 'Commission rate deleted: :what', 'rule' => 'How commission comes, changed: :what'],
];
