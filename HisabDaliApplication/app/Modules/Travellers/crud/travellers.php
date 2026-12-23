<?php

// M44.02 Who travels with the agency (travellers). Pages /panel/travellers. Business panel, module M44. Batch 27.
// Generated with: php artisan hisab:crud travellers. Hand-added after generating (keep when regenerating): the
// encrypted fields (EncryptsSensitive) and Support\Travellers as the only writer, last four signs only, the page that
// shows whole numbers, papers in M34, what a journey still needs, health only with a yes, the list of papers to
// delete, permission service.travel.traveller.manage on every write, the module:M44 gate, one form view.

return [
    'model' => 'Traveller',
    'table' => 'travellers',
    'route' => 'travellers',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M44.02',
    'permission' => 'service.travel.traveller',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true],
        'name_bn' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        'relation' => ['type' => 'text', 'max' => 40, 'list' => false],
        'nationality' => ['type' => 'text', 'max' => 60, 'required' => true, 'default' => 'Bangladeshi', 'list' => false],
        'passport_issued_on' => ['type' => 'date', 'list' => false],
        'passport_until' => ['type' => 'date'],
        'visa_country' => ['type' => 'text', 'max' => 60, 'list' => false],
        'visa_kind' => ['type' => 'text', 'max' => 40, 'list' => false],
        'visa_until' => ['type' => 'date'],
        'active' => ['type' => 'boolean', 'default' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'যাত্রী ও কাগজপত্র', 'singular' => 'যাত্রী',
            'fields' => ['name' => 'নাম (পাসপোর্টে যেমন)', 'name_bn' => 'নাম (বাংলায়)', 'relation' => 'যিনি বুক করেন তাঁর কে হন', 'nationality' => 'জাতীয়তা', 'passport_issued_on' => 'পাসপোর্ট দেওয়ার তারিখ', 'passport_until' => 'পাসপোর্টের মেয়াদ শেষ', 'visa_country' => 'কোন দেশের ভিসা', 'visa_kind' => 'ভিসার ধরন', 'visa_until' => 'ভিসার মেয়াদ শেষ', 'active' => 'তালিকায় আছেন'],
            'help' => ['name' => 'পাসপোর্টের বানানে, ইংরেজি বড় হাতের অক্ষরে। টিকিট ও ভিসায় এই নামই লাগে।'],
        ],
        'en' => [
            'title' => 'Travellers and papers', 'singular' => 'Traveller',
            'fields' => ['name' => 'Name (as in the passport)', 'name_bn' => 'Name (in Bangla)', 'relation' => 'What they are to the person who books', 'nationality' => 'Nationality', 'passport_issued_on' => 'Passport issued on', 'passport_until' => 'Passport valid until', 'visa_country' => 'Visa of which country', 'visa_kind' => 'Kind of visa', 'visa_until' => 'Visa valid until', 'active' => 'In the list'],
            'help' => ['name' => 'Spelt as in the passport, in capital letters. Tickets and visas need this name.'],
        ],
    ],
    'examples' => [
        ['name' => 'SAMPLE TRAVELLER', 'name_bn' => 'নমুনা যাত্রী', 'nationality' => 'Bangladeshi', 'passport_until' => '2031-05-10', 'active' => '1'],
        ['name' => 'SAMPLE TRAVELLER TWO', 'name_bn' => 'নমুনা যাত্রী দুই', 'nationality' => 'Bangladeshi', 'passport_until' => '2032-01-31', 'active' => '1'],
    ],

    'menu' => false, // the menu of a travel agency has it (PanelMenu)
];
