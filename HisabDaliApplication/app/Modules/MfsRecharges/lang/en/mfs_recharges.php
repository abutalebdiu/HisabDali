<?php

/** Flexiload and recharge (M65.04). Added by hand (batch 39). */
return [
    'title' => 'Flexiload and recharge',
    'nav' => ['index' => 'Recharge sold', 'loads' => 'Buy balance', 'report' => 'By month'],
    'fields' => ['float_id' => 'Which company', 'amount' => 'Recharge for how much', 'taken' => 'The customer paid', 'n' => 'How many recharges', 'day' => 'For which day', 'account_id' => 'Where you paid from', 'paid' => 'How much you paid', 'got' => 'How much balance came', 'total_amount' => 'How much in all'],
    'one' => 'One recharge', 'whole' => 'Write the total of a day',
    'pack' => ['title' => 'A pack of minutes or data at another price', 'help' => 'Above, write what left the balance; here, what the customer paid. What he paid more is written as your earnings.'],
    'none' => 'No recharge balance has been added yet.', 'add_float' => 'Add a balance',
    'agent_too' => 'If you also sell recharge from an agent account such as bKash or Nagad, switch that on at "Rates and rules".',
    'no_credit' => 'Recharge on credit cannot be written here, because that would need the name of the customer.',
    'today' => ['title' => 'Recharge today', 'sold' => 'today :n, :sum', 'earned' => 'Earned today :sum', 'earned_help' => 'Commission that came at once, what packs brought on top and what came on top of bought balance. Commission that comes later is not in it.', 'last' => 'Last entries', 'many' => 'total of :n', 'taken' => 'customer paid :sum', 'nothing' => 'Nothing written today yet'],
    'loads' => ['title' => 'Buying recharge balance', 'help' => 'Write both what you paid and how much balance came. What came on top is written as commission.', 'save' => 'Write the purchase', 'list' => 'Bought before', 'row_got' => 'got :got', 'row' => 'paid :paid, got :got', 'top' => ':sum on top', 'from' => 'from :where'],
    'report' => ['by_word' => 'Show by', 'by' => ['company' => 'Company', 'day' => 'Day'], 'cols' => ['n' => 'How many', 'amount' => 'Left the balance', 'taken' => 'Customers paid', 'paid' => 'Paid for balance', 'got' => 'Balance that came', 'earned' => 'Earned'], 'help' => 'Earned = commission that came at once, what packs brought on top and what came on top of bought balance. Commission that comes later in one sum is on the page "Commission and earnings".'],
    'done' => ['sold' => 'Recharge :name :sum is written', 'bought' => 'Balance :name :sum is added'],
    'errors' => [
        'company' => 'First pick the company of the recharge', 'late' => 'Only your own last entry can be taken back, within some minutes. Ask the owner or manager for others.',
        'load_float' => 'Pick a recharge balance from the list', 'load_account' => 'Pick from the list where you paid from', 'load_less' => 'The balance that came cannot be less than what you paid. If a charge was taken, write it apart as a cost.',
    ],
];
