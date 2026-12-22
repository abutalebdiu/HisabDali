<?php

// M32.05 Paying HisabDali's own bills online, in English. Added by hand (batch 16).

return [
    'title' => 'Pay online now',
    'help' => 'It counts as soon as you have paid, there is no check to wait for. Give your PIN or card number only on the payment company\'s own page, never to us.',
    'way' => 'The way to pay',
    'or_by_hand' => 'Or send the money yourself and tell us',
    'online' => 'Online payment',
    'online_way' => ':way (paid online)',
    'by_company' => 'Told by the payment company',
    'already' => 'The money of your last payment has arrived. There is nothing more to pay.',
    'review' => 'We are checking the money you paid. Please do not pay again, we will tell you when it is done.',
    'closed_claim' => 'The money came online (:number), so these details were not checked. If you sent money this way too, tell us and you get it back.',
    'back_due' => ':amount goes back to you (:why), by :time.',
    'back_sent' => ':amount was sent back (:why); we wait for the payment company\'s answer.',
    'back_done' => ':amount was given back (:why), :time. Reference: :ref',
    'back_why' => ['late' => 'the money came after it was cancelled', 'double' => 'the money for the same thing came twice', 'refused' => 'the payment was not accepted'],
    'errors' => [
        'bill_closed' => 'This cannot be paid now. It is paid or cancelled, or the details you sent are being checked.',
        'in_review' => 'We are checking your last payment. Please do not pay again now.',
        'txn_online' => 'This transaction ID belongs to online payment :number. That money was already used for something else, so it cannot be approved here.',
    ],
    'notify' => [
        'refund_due_title' => 'You get :amount back', 'refund_due_body' => 'The money that came for :number is not needed any more. It goes back the way you paid it.',
        'refunded_title' => ':amount was given back', 'refunded_body' => 'The money you paid for :number went back the way you paid it.',
    ],
    'notice' => [
        'claim_title' => ':number: look at the details sent by hand', 'claim_body' => 'Transaction ID :txn was closed without a check because the money came online. If that money came too, it has to be given back.',
    ],
];
