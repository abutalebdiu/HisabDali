<?php

// M17.08 Real weight, quantity or price of an online order: words in English. Added by hand (batch 14).

return [
    'title' => 'Is the real weight or price different?',
    'help' => 'Type only what changed. Up to :percent% less than ordered changes at once and the buyer pays less. Much less, or more, needs the buyer\'s yes first. Type 0 for a product you cannot send at all.',
    'qty' => 'Real quantity',
    'rate' => 'Price of one unit (if lower)',
    'reason' => 'Why',
    'reasons' => ['weight' => 'It weighs differently', 'quality' => 'The quality is a little lower', 'short' => 'Not everything can be sent', 'other' => 'Another reason'],
    'note' => 'Anything to tell the buyer',
    'save' => 'Write the change',
    'gone' => 'left out',
    'total' => 'Total from :old to :new',
    'waits_title' => 'Waiting for the buyer\'s answer',
    'waits_until' => 'Without an answer by :time the order stays as it was. It cannot be packed or sent until then.',
    'withdraw' => 'Take it back, I will send it as ordered',
    'buyer_title' => 'The seller would like to change your order. Is that fine?',
    'buyer_until' => 'Answer by :time. Without an answer the order stays as it was.',
    'yes' => 'Yes, send it like this',
    'no' => 'No, as I ordered it',
    'done' => [
        'asked' => ':number: the buyer has been told. The order changes when they agree.',
        'changed' => ':number: the order now follows the real weight.',
        'withdrawn' => 'Taken back. The order is as it was.',
        'yes' => 'Thank you. Order :number has been changed.',
        'no' => 'All right. Order :number stays as it was; the seller has been told.',
    ],
];
