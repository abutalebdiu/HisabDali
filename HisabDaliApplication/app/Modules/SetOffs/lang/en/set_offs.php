<?php

/** Dues of one person set off against each other (M57.06, M13.05). Added by hand (batch 35). */
return [
    'title' => 'Settle dues',
    'they_owe' => 'They owe you',
    'we_owe' => 'You owe them',
    'we_owe_goods' => 'Goods on credit',
    'what' => 'What',
    'before' => 'Before',
    'cut' => 'Set off',
    'after' => 'Left',
    'save' => 'Set off',
    'print' => 'Print',
    'undo' => 'It was a mistake, take it back',
    'undone' => 'Taken back on :day. Reason: :reason',
    'left_after' => 'They still owe you',
    'too_much' => 'This is more than they owe you',
    'from_loan' => 'Set off against dues (they owe :sum)',
    'voucher' => 'Paper :number',
    'of_voucher' => 'See the dues before and after',
    'sign_us' => 'Our signature',
    'sign_them' => 'Their signature',
    'none' => [
        'they' => ':name owes you nothing now, so there is nothing to set off.',
        'we' => 'You owe :name nothing for goods or dadon now, so there is nothing to set off.',
    ],
    'fields' => [
        'party' => 'With whom',
        'done_on' => 'Day',
        'goods' => 'Off the dues for goods',
        'loan' => 'Off the dadon',
        'note' => 'Note',
        'reason' => 'Why you take it back',
    ],
    'help' => [
        'what' => 'The same sum comes off what they owe you and what you owe them. No money changes hands.',
        'proposal' => 'Goods first, then the oldest dadon: :sum can be set off this way. Change the sums if you like.',
        'left' => 'Open now: :sum',
        'no_money' => 'No money changed hands, only both dues became smaller.',
        'undo' => 'Both dues go back to what they were, and the instalments of the dadon open again.',
    ],
    'lines' => [
        'goods' => 'Off the dues for goods',
    ],
    'done' => [
        'saved' => 'The dues are set off.',
        'undone' => 'The setting off was taken back.',
    ],
    'errors' => [
        'party' => 'Choose with whom you settle',
        'total' => 'Both sides must be set off by the same sum',
        'nothing' => 'Write how much to set off',
        'over_owed' => 'On that day and now they owe you :left, no more can be set off',
        'over_goods' => 'On that day and now you owe :left for goods, no more can be set off',
        'over_loan' => ':name had :left open on that day and now, no more can be set off',
        'loan' => 'Nothing is open on this dadon on that day and now',
    ],
];
