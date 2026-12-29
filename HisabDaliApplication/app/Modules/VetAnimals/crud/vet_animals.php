<?php

// M78.01 Animals of a vet clinic and their owners. Definition for: php artisan hisab:crud vet_animals.
// Changed by hand after that (batch 45; keep when regenerating): the owner is a party (search, or typed with name and mobile), the age can be
// "about so old", a flock is one row with its count, state (dead, sold, gone) has a small form of its own, no delete, and the page of an animal
// is written by hand. Written by Support\Animals.

return [
    'model' => 'VetAnimal',
    'table' => 'vet_animals',
    'route' => 'vet_animals',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M78.01',
    'permission' => 'health.vet.animal',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'required' => true],
        'species' => ['type' => 'select', 'options' => ['cow', 'buffalo', 'goat', 'sheep', 'horse', 'dog', 'cat', 'chicken', 'duck', 'pigeon', 'bird', 'rabbit', 'other'], 'required' => true, 'default' => 'cow'],
        'species_word' => ['type' => 'text', 'max' => 40],
        'name' => ['type' => 'text', 'max' => 60, 'searchable' => true, 'help' => true],
        'tag' => ['type' => 'text', 'max' => 40, 'searchable' => true, 'help' => true],
        'count' => ['type' => 'integer', 'min' => 1, 'max' => 100000, 'required' => true, 'default' => 1, 'help' => true],
        'breed' => ['type' => 'text', 'max' => 60],
        'sex' => ['type' => 'select', 'options' => ['female', 'male', 'both']],
        'born_on' => ['type' => 'date', 'help' => true],
        'colour' => ['type' => 'text', 'max' => 80],
        'note' => ['type' => 'longtext', 'max' => 300, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'পশু ও মালিক', 'singular' => 'পশু',
            'fields' => ['party_id' => 'মালিক', 'species' => 'কী পশু', 'species_word' => 'কী পশু (নিজের কথায়)', 'name' => 'নাম বা চেনার কথা', 'tag' => 'ট্যাগ বা কানের নম্বর', 'count' => 'কয়টি', 'breed' => 'জাত', 'sex' => 'পুরুষ না স্ত্রী', 'born_on' => 'জন্মের দিন', 'colour' => 'রং বা দাগ', 'note' => 'নোট'],
            'options' => ['species' => ['cow' => 'গরু', 'buffalo' => 'মহিষ', 'goat' => 'ছাগল', 'sheep' => 'ভেড়া', 'horse' => 'ঘোড়া', 'dog' => 'কুকুর', 'cat' => 'বিড়াল', 'chicken' => 'মুরগি', 'duck' => 'হাঁস', 'pigeon' => 'কবুতর', 'bird' => 'পাখি', 'rabbit' => 'খরগোশ', 'other' => 'অন্য'], 'sex' => ['female' => 'স্ত্রী', 'male' => 'পুরুষ', 'both' => 'দুই রকমই আছে']],
            'help' => ['name' => 'যেমন: লালি, বড় ষাঁড়টা। না লিখলেও চলে।', 'tag' => 'থাকলে লিখুন।', 'count' => 'একটি পশু হলে ১। মুরগির ঝাঁক বা পাল একসঙ্গে হলে মোট কয়টি।', 'born_on' => 'জানা থাকলে। না জানলে পাশে আন্দাজ বয়স লিখুন।'],
        ],
        'en' => [
            'title' => 'Animals and owners', 'singular' => 'Animal',
            'fields' => ['party_id' => 'Owner', 'species' => 'Which animal', 'species_word' => 'Which animal (own words)', 'name' => 'Name or how it is known', 'tag' => 'Tag or ear number', 'count' => 'How many', 'breed' => 'Breed', 'sex' => 'Male or female', 'born_on' => 'Day of birth', 'colour' => 'Colour or marks', 'note' => 'Note'],
            'options' => ['species' => ['cow' => 'Cow', 'buffalo' => 'Buffalo', 'goat' => 'Goat', 'sheep' => 'Sheep', 'horse' => 'Horse', 'dog' => 'Dog', 'cat' => 'Cat', 'chicken' => 'Chicken', 'duck' => 'Duck', 'pigeon' => 'Pigeon', 'bird' => 'Bird', 'rabbit' => 'Rabbit', 'other' => 'Other'], 'sex' => ['female' => 'Female', 'male' => 'Male', 'both' => 'Both']],
            'help' => ['name' => 'Such as Lali, or the big bull. May be left empty.', 'tag' => 'If there is one.', 'count' => '1 for one animal. For a flock or herd kept together, how many in all.', 'born_on' => 'If it is known. If not, write about how old beside it.'],
        ],
    ],

    'examples' => [
        ['species' => 'cow', 'name' => 'নমুনা গরু', 'count' => 1],
        ['species' => 'chicken', 'name' => 'নমুনা ঝাঁক', 'count' => 200],
    ],
];
