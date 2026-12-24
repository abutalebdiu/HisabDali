<?php

// M41.03 Regular dues: subscriptions (M48.02) and savings (M49.02). Batch 30.
return [
    'titles' => ['subscription' => 'মাসিক চাঁদা', 'saving' => 'সদস্যের সঞ্চয়', 'flat_charge' => 'সার্ভিস চার্জ', 'flat_reserve' => 'রিজার্ভ ফান্ড', 'flat_extra' => 'বাড়তি পাওনা'],
    'freqs' => ['weekly' => 'প্রতি সপ্তাহে', 'monthly' => 'প্রতি মাসে', 'yearly' => 'প্রতি বছরে'],
    'errors' => [
        'amount' => 'টাকার অঙ্ক লিখুন।',
        'freq' => 'সপ্তাহ, মাস বা বছর বেছে নিন।',
        'there' => 'এই মানুষের একটি হার আগে থেকেই চালু আছে। সেটি বদলান বা শেষ করুন।',
        'ended' => 'এই হার তার আগেই শেষ হয়ে গেছে।',
        'day' => 'এই তারিখে কোনো কিস্তি নেই।',
    ],
];
