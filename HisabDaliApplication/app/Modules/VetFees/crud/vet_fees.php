<?php

// M78.02, M78.04 Fees of a vet clinic and the charge of a farm visit: kind, animal, taka, from which day. Definition for: php artisan hisab:crud vet_fees.
// Changed by hand after that (batch 45; keep when regenerating): written by Support\VetFees (one row for a kind, an animal, a name and a day),
// a list to hang up, no delete of a fee whose day is over (a new one is written). No fee is proposed.

return [
    'model' => 'VetFee',
    'table' => 'vet_fees',
    'route' => 'vet_fees',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M78.02',
    'permission' => 'health.vet.fee',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['clinic', 'again', 'farm', 'further', 'way', 'work'], 'required' => true, 'default' => 'clinic'],
        'name' => ['type' => 'text', 'max' => 80, 'searchable' => true, 'help' => true],
        'species' => ['type' => 'select', 'options' => ['cow', 'buffalo', 'goat', 'sheep', 'horse', 'dog', 'cat', 'chicken', 'duck', 'pigeon', 'bird', 'rabbit', 'other'], 'help' => true],
        'amount' => ['type' => 'money_or_zero', 'required' => true, 'help' => true],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'within_days' => ['type' => 'integer', 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফি ও চার্জ', 'singular' => 'ফি',
            'fields' => ['kind' => 'কিসের জন্য', 'name' => 'কাজের নাম', 'species' => 'কোন পশুর জন্য', 'amount' => 'টাকা', 'starts_on' => 'কবে থেকে', 'within_days' => 'শেষ ভিজিটের কত দিনের মধ্যে'],
            'options' => ['kind' => ['clinic' => 'ক্লিনিকে দেখা', 'again' => 'আবার দেখানো', 'farm' => 'খামারে গিয়ে দেখা', 'further' => 'বাড়তি প্রতিটি পশু', 'way' => 'যাতায়াত, প্রতি কিলোমিটার', 'work' => 'অন্য কাজ'], 'species' => ['cow' => 'গরু', 'buffalo' => 'মহিষ', 'goat' => 'ছাগল', 'sheep' => 'ভেড়া', 'horse' => 'ঘোড়া', 'dog' => 'কুকুর', 'cat' => 'বিড়াল', 'chicken' => 'মুরগি', 'duck' => 'হাঁস', 'pigeon' => 'কবুতর', 'bird' => 'পাখি', 'rabbit' => 'খরগোশ', 'other' => 'অন্য']],
            'help' => ['name' => 'যেমন: অপারেশন, ড্রেসিং।', 'species' => 'খালি রাখলে সব পশুর জন্য।', 'amount' => 'টাকা না নিলে ০ লিখুন।', 'starts_on' => 'এই দিন থেকে নতুন টাকা। আগের বিল বদলায় না।', 'within_days' => 'একই পশু এত দিনের মধ্যে আবার এলে এই ফি।'],
        ],
        'en' => [
            'title' => 'Fees and charges', 'singular' => 'Fee',
            'fields' => ['kind' => 'For what', 'name' => 'Name of the work', 'species' => 'For which animal', 'amount' => 'Taka', 'starts_on' => 'From which day', 'within_days' => 'Within how many days of the last visit'],
            'options' => ['kind' => ['clinic' => 'Visit at the clinic', 'again' => 'Coming again', 'farm' => 'Visit at a farm', 'further' => 'Each further animal', 'way' => 'The way, for each kilometre', 'work' => 'Other work'], 'species' => ['cow' => 'Cow', 'buffalo' => 'Buffalo', 'goat' => 'Goat', 'sheep' => 'Sheep', 'horse' => 'Horse', 'dog' => 'Dog', 'cat' => 'Cat', 'chicken' => 'Chicken', 'duck' => 'Duck', 'pigeon' => 'Pigeon', 'bird' => 'Bird', 'rabbit' => 'Rabbit', 'other' => 'Other']],
            'help' => ['name' => 'Such as operation or dressing.', 'species' => 'Left empty, it holds for all animals.', 'amount' => 'Write 0 if nothing is taken.', 'starts_on' => 'The new sum counts from this day. Bills written before stay as they are.', 'within_days' => 'When the same animal comes back within so many days, this fee counts.'],
        ],
    ],

    'examples' => [
        ['kind' => 'clinic', 'amount' => 0, 'starts_on' => '2027-01-01'],
        ['kind' => 'farm', 'amount' => 0, 'starts_on' => '2027-01-01'],
    ],
];
