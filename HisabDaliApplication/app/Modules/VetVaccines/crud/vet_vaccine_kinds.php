<?php

// M78.03 The clinic's own list: after how long a vaccine is given again, by animal. Definition for: php artisan hisab:crud vet_vaccine_kinds.
// Changed by hand after that (batch 45; keep when regenerating): the key health.vet.vaccine.record for writing, no page of one row, a name
// stands once for an animal, and drafts with their source (CarePlans\Support\CareDrafts) that are saved only on a press.

return [
    'model' => 'VetVaccineKind',
    'table' => 'vet_vaccine_kinds',
    'route' => 'vet_vaccine_kinds',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M78.03',
    'permission' => 'health.vet.vaccine',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'species' => ['type' => 'select', 'options' => ['cow', 'buffalo', 'goat', 'sheep', 'horse', 'dog', 'cat', 'chicken', 'duck', 'pigeon', 'bird', 'rabbit', 'other'], 'help' => true],
        'again_n' => ['type' => 'integer', 'min' => 1, 'max' => 3650, 'required' => true, 'help' => true],
        'again_unit' => ['type' => 'select', 'options' => ['day', 'week', 'month', 'year'], 'required' => true, 'default' => 'day'],
        'note' => ['type' => 'text', 'max' => 300, 'list' => false, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কোন টিকা কত দিন পর', 'singular' => 'টিকা',
            'fields' => ['name' => 'টিকার নাম', 'species' => 'কোন পশুর জন্য', 'again_n' => 'কত পরে আবার', 'again_unit' => 'দিন, সপ্তাহ, মাস না বছর', 'note' => 'নোট বা সূত্র'],
            'options' => ['species' => ['cow' => 'গরু', 'buffalo' => 'মহিষ', 'goat' => 'ছাগল', 'sheep' => 'ভেড়া', 'horse' => 'ঘোড়া', 'dog' => 'কুকুর', 'cat' => 'বিড়াল', 'chicken' => 'মুরগি', 'duck' => 'হাঁস', 'pigeon' => 'কবুতর', 'bird' => 'পাখি', 'rabbit' => 'খরগোশ', 'other' => 'অন্য'], 'again_unit' => ['day' => 'দিন', 'week' => 'সপ্তাহ', 'month' => 'মাস', 'year' => 'বছর']],
            'help' => ['name' => 'টিকা দেওয়ার সময় যে নাম লেখেন সেটাই লিখুন।', 'species' => 'খালি রাখলে সব পশুর জন্য।', 'again_n' => 'প্যাকেটে বা চিকিৎসকের কথায় যা আছে। আমরা কিছু ঠিক করে দিই না।', 'note' => 'কোথা থেকে জেনেছেন, লিখে রাখতে পারেন।'],
        ],
        'en' => [
            'title' => 'Which vaccine after how long', 'singular' => 'Vaccine',
            'fields' => ['name' => 'Name of the vaccine', 'species' => 'For which animal', 'again_n' => 'Again after', 'again_unit' => 'Days, weeks, months or years', 'note' => 'Note or source'],
            'options' => ['species' => ['cow' => 'Cow', 'buffalo' => 'Buffalo', 'goat' => 'Goat', 'sheep' => 'Sheep', 'horse' => 'Horse', 'dog' => 'Dog', 'cat' => 'Cat', 'chicken' => 'Chicken', 'duck' => 'Duck', 'pigeon' => 'Pigeon', 'bird' => 'Bird', 'rabbit' => 'Rabbit', 'other' => 'Other'], 'again_unit' => ['day' => 'Days', 'week' => 'Weeks', 'month' => 'Months', 'year' => 'Years']],
            'help' => ['name' => 'Write the name you use when you give it.', 'species' => 'Left empty, it holds for all animals.', 'again_n' => 'What the packet or the vet says. Nothing is set by us.', 'note' => 'You may write where you know it from.'],
        ],
    ],

    'examples' => [
        ['name' => 'নমুনা টিকা', 'species' => 'cow', 'again_n' => 6, 'again_unit' => 'month'],
        ['name' => 'আরেকটা নমুনা টিকা', 'again_n' => 21, 'again_unit' => 'day'],
    ],
];
