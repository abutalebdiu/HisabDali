<?php

// M53.01 Members of a family (family_members). Pages /panel/family_members.
// Generated with: php artisan hisab:crud family_members. Changed by hand after that (batch 32; keep when regenerating): Support\Members is the
// only writer, the head of the family stands in the list from the start, a member may get a login (a membership with one of four levels,
// Support\Levels), is stopped and brought back and deleted only while nothing is written under the name, and the page "who sees what".
// Only with module M53.

return [
    'model' => 'FamilyMember',
    'table' => 'family_members',
    'route' => 'family_members',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M53.01',
    'permission' => 'home.family.member',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true, 'help' => true],
        'relation' => ['type' => 'select', 'options' => ['husband', 'wife', 'son', 'daughter', 'father', 'mother', 'brother', 'sister', 'other'], 'required' => true, 'default' => 'son'],
        'relation_words' => ['type' => 'text', 'max' => 40, 'list' => false, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'পরিবারের সদস্য', 'singular' => 'সদস্য',
            'fields' => ['name' => 'নাম', 'relation' => 'সম্পর্ক', 'relation_words' => 'অন্য হলে কী হন'],
            'options' => ['relation' => ['husband' => 'স্বামী', 'wife' => 'স্ত্রী', 'son' => 'ছেলে', 'daughter' => 'মেয়ে', 'father' => 'বাবা', 'mother' => 'মা', 'brother' => 'ভাই', 'sister' => 'বোন', 'other' => 'অন্য']],
            'help' => ['name' => 'যে নামে বাড়িতে ডাকেন, সেটাই দিতে পারেন।', 'relation_words' => 'যেমন: দাদি, চাচা, ভাবি'],
        ],
        'en' => [
            'title' => 'Family members', 'singular' => 'Member',
            'fields' => ['name' => 'Name', 'relation' => 'Relation', 'relation_words' => 'If other, who'],
            'options' => ['relation' => ['husband' => 'Husband', 'wife' => 'Wife', 'son' => 'Son', 'daughter' => 'Daughter', 'father' => 'Father', 'mother' => 'Mother', 'brother' => 'Brother', 'sister' => 'Sister', 'other' => 'Other']],
            'help' => ['name' => 'The name you use at home is fine.', 'relation_words' => 'For example: grandmother, uncle, sister-in-law'],
        ],
    ],

    'examples' => [
        ['name' => 'রাশেদা', 'relation' => 'wife'],
        ['name' => 'তামিম', 'relation' => 'son'],
    ],
];
