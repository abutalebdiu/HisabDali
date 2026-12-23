<?php

// M81.09 A service bill paid online, in English. Added by hand (batch 23).

return [
    'title' => 'Pay online now',
    'help' => 'Give your PIN or card number only on the page of the payment company. Never tell it to the provider or to us.',
    'or_hand' => 'If you paid by hand, do not pay here again.',
    'way' => 'How you pay',
    'bill' => 'Bill',
    'pay' => 'Pay :amount by :way',
    'already' => 'The money of your last payment has arrived. You need not pay again.',
    'failed' => 'The last payment did not go through. Please try again.',
    'cancelled' => 'You cancelled the last payment.',
    'asking' => 'We are asking about the last payment. If money was taken from you, wait a little and do not pay again.',
    'review' => 'We are checking your payment. Do not pay again, by hand neither. We will tell you when it is done.',
    'kept' => 'Your :amount is with the payment company, the provider does not have it yet. If something is wrong with the work, tell us before :day.',
    'txn' => 'Transaction ID',
    'back_due' => ':amount goes back to you (:why), by :time.',
    'back_sent' => ':amount was sent back (:why), we wait for the answer of the payment company.',
    'back_done' => ':amount was paid back (:why), :time. Reference: :ref',
    'reasons' => ['late' => 'nothing had to be paid for this bill any more', 'double' => 'this bill was paid twice', 'refused' => 'the payment was not accepted'],
    'panel' => [
        'running' => 'The buyer may be paying online right now. Ask before you take cash.',
        'review' => 'Money of the buyer came online and HisabDali is checking it. Do not take cash now.',
        'paid' => 'The buyer paid :amount by :way. Do not take it again by hand.',
        'will_get' => 'You get :net, :kept is kept.',
        'got' => ':net was sent to you, :kept was kept. Reference: :ref',
        'ready' => 'The money can be sent to you now.',
        'link' => 'All money paid online',
        'money_intro' => 'Money for a service bill paid online stays with the payment company for a short time. If the buyer does not complain, it comes to your account less what HisabDali gets.',
        'payouts_intro' => 'What buyers pay online for services is sent to your account together, less what HisabDali gets.',
        'count' => 'Number: :count',
        'account' => 'You have not said to which account the money should go. Please give one first.',
        'account_link' => 'Give an account',
    ],
    'errors' => [
        'bill_closed' => 'This bill cannot be paid online now. Look at the page again, it may be paid already.',
        'in_review' => 'We are checking your last payment. Do not pay again now.',
    ],
    'books_note' => 'Online money of service bill :number',
    'audit' => ['released' => 'The money of service bill :number was sent to the provider'],
    'notice' => [
        'buyer' => [
            'refund_due' => ['title' => 'You get :amount back', 'body' => 'Bill :bill: :why. The money goes back the way you paid it.'],
            'refunded' => ['title' => ':amount was paid back', 'body' => 'The extra money you paid for bill :bill went back the way you paid it. Reference: :ref'],
        ],
        'provider' => [
            'money_sent' => ['title' => 'Online money was sent', 'body' => ':amount for service bill :bill was sent to your account. Please check that it has arrived.'],
        ],
    ],
];
