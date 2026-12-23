<?php

// M34.03 Document type catalog: the kinds of paper the platform knows
// (trade licence, TIN, fitness ...), who they are for, whether they end,
// how long they usually run and how early to remind. Run by the platform
// admin; every document of every business picks its type from here.
// Generated with: php artisan hisab:crud document_types. Hand-added after
// generating (keep when regenerating): business_types, the reminder days as
// a list of numbers, archive and restore in place of delete (stored papers
// keep their type), audit, and the count of papers per type. The starting
// list is written by the migration.

return [
    'model' => 'DocumentType',
    'table' => 'document_types',
    'route' => 'document_types',
    'area' => 'admin',
    'module' => 'M34.03',
    'permission' => 'admin.master_data',
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'group_key' => ['type' => 'select', 'options' => ['licence', 'tax', 'vehicle', 'land', 'agreement', 'person', 'other'], 'required' => true, 'default' => 'other'],
        'owner_kinds' => ['type' => 'checkboxes', 'options' => ['business', 'land', 'vehicle', 'asset', 'party', 'staff', 'traveller'], 'required' => false, 'help' => true, 'list' => false],
        'has_expiry' => ['type' => 'boolean', 'default' => true, 'help' => true],
        'validity_months' => ['type' => 'integer', 'min' => 1, 'max' => 240, 'required' => false, 'help' => true],
        'remind_days' => ['type' => 'text', 'max' => 60, 'required' => false, 'help' => true],
        'asks_number' => ['type' => 'boolean', 'default' => true, 'help' => true, 'list' => false],
        'note_bn' => ['type' => 'text', 'max' => 200, 'required' => false, 'help' => true, 'list' => false],
        'note_en' => ['type' => 'text', 'max' => 200, 'required' => false, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 9999, 'required' => true, 'default' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাগজের ধরন',
            'singular' => 'কাগজের ধরন',
            'fields' => [
                'key' => 'কোড', 'name_bn' => 'নাম (বাংলা)', 'name_en' => 'নাম (ইংরেজি)', 'group_key' => 'দল', 'owner_kinds' => 'কার কাগজ',
                'has_expiry' => 'মেয়াদ আছে', 'validity_months' => 'সাধারণত কত মাস চলে', 'remind_days' => 'কত দিন আগে মনে করাবে',
                'asks_number' => 'নম্বর চাইবে', 'note_bn' => 'ফর্মে যা লেখা থাকবে (বাংলা)', 'note_en' => 'ফর্মে যা লেখা থাকবে (ইংরেজি)', 'sort' => 'ক্রম',
            ],
            'options' => [
                'group_key' => ['licence' => 'লাইসেন্স', 'tax' => 'কর ও ভ্যাট', 'vehicle' => 'গাড়ির কাগজ', 'land' => 'জমির কাগজ', 'agreement' => 'চুক্তি', 'person' => 'মানুষের কাগজ', 'other' => 'অন্যান্য'],
                'owner_kinds' => ['business' => 'ব্যবসা', 'land' => 'জমি', 'vehicle' => 'গাড়ি', 'asset' => 'অন্য সম্পদ', 'party' => 'পার্টি', 'staff' => 'কর্মী', 'traveller' => 'যাত্রী (ট্রাভেল এজেন্সি)'],
            ],
            'help' => [
                'key' => 'ছোট হাতের ইংরেজি অক্ষর, সংখ্যা ও _; পরে বদলানো যায় না।',
                'owner_kinds' => 'কোনোটায় টিক না দিলে সবার জন্য।',
                'has_expiry' => 'টিক দিলে মেয়াদের তারিখ চাইবে, আর শেষ হওয়ার আগে মনে করাবে।',
                'validity_months' => 'কাগজের তারিখ দিলে মেয়াদ শেষের তারিখ নিজে থেকে বসবে; ব্যবহারকারী বদলাতে পারবেন। জানা না থাকলে খালি রাখুন।',
                'remind_days' => 'কমা দিয়ে লিখুন, যেমন: ৩০, ৭, ১। খালি রাখলে সাধারণ নিয়ম চলবে।',
                'asks_number' => 'লাইসেন্স বা নিবন্ধনের নম্বর থাকলে টিক দিন।',
                'note_bn' => 'ধরন বাছলে ফর্মে এই কথা দেখাবে।',
            ],
        ],
        'en' => [
            'title' => 'Document types',
            'singular' => 'Document type',
            'fields' => [
                'key' => 'Code', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'group_key' => 'Group', 'owner_kinds' => 'Whose paper',
                'has_expiry' => 'Has an end date', 'validity_months' => 'Usually runs for (months)', 'remind_days' => 'Remind this many days before',
                'asks_number' => 'Asks for a number', 'note_bn' => 'Text on the form (Bangla)', 'note_en' => 'Text on the form (English)', 'sort' => 'Order',
            ],
            'options' => [
                'group_key' => ['licence' => 'Licences', 'tax' => 'Tax and VAT', 'vehicle' => 'Vehicle papers', 'land' => 'Land papers', 'agreement' => 'Agreements', 'person' => 'Papers of a person', 'other' => 'Other'],
                'owner_kinds' => ['business' => 'Business', 'land' => 'Land', 'vehicle' => 'Vehicle', 'asset' => 'Other asset', 'party' => 'Party', 'staff' => 'Staff', 'traveller' => 'Traveller (travel agency)'],
            ],
            'help' => [
                'key' => 'Lower-case letters, digits and _; cannot be changed later.',
                'owner_kinds' => 'Tick none to offer it for every record.',
                'has_expiry' => 'Asks for the end date and reminds before it.',
                'validity_months' => 'Fills in the end date from the paper\'s date; the user can change it. Leave empty when not known.',
                'remind_days' => 'Separate with commas, for example: 30, 7, 1. Empty uses the general rule.',
                'asks_number' => 'Tick it when the paper has a licence or registration number.',
                'note_bn' => 'Shown on the form when this type is chosen.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'pond_permit', 'name_bn' => 'পুকুরের অনুমতি', 'name_en' => 'Pond permit', 'group_key' => 'land', 'has_expiry' => true, 'validity_months' => 24, 'asks_number' => true, 'sort' => 600],
        ['key' => 'club_paper', 'name_bn' => 'সমিতির নিবন্ধন', 'name_en' => 'Association registration', 'group_key' => 'other', 'has_expiry' => false, 'asks_number' => true, 'sort' => 610],
    ],

    'menu' => false, // AdminMenu links it (master data group)
];
