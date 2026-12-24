<?php

// M49.01 What M10 and community_people cannot hold of a member of an association (coop_members): the person is a party with the role member.
// The fields in the form of hisab:crud, by hand (batch 30). Do not generate over the module: there is no page of this table by itself;
// /panel/coop_members lists the people of M10 with this row, Support\Members is the only writer, and who wrote the word of the member about
// SMS (sms_ok_on, sms_ok_by) and the last print of the passbook are set by the software.

return [
    'model' => 'CoopMember',
    'table' => 'coop_members',
    'route' => 'coop_members',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M49.01',
    'permission' => 'community.association.member',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'guardian' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'occupation' => ['type' => 'text', 'max' => 60],
        'nominee_name' => ['type' => 'text', 'max' => 100, 'list' => false],
        'nominee_relation' => ['type' => 'text', 'max' => 60, 'list' => false],
        'nominee_share' => ['type' => 'text', 'max' => 100, 'list' => false],
        'sms_ok' => ['type' => 'boolean', 'default' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'সদস্য', 'singular' => 'সদস্য', 'fields' => ['guardian' => 'বাবা বা স্বামীর নাম', 'occupation' => 'পেশা', 'nominee_name' => 'নমিনির নাম', 'nominee_relation' => 'সম্পর্ক', 'nominee_share' => 'নমিনি কতটা পাবেন (কথায়)', 'sms_ok' => 'SMS-এ হিসাব পেতে রাজি']],
        'en' => ['title' => 'Members', 'singular' => 'Member', 'fields' => ['guardian' => 'Name of father or husband', 'occupation' => 'Occupation', 'nominee_name' => 'Name of the nominee', 'nominee_relation' => 'Relation', 'nominee_share' => 'How much the nominee gets (in words)', 'sms_ok' => 'Agrees to get the account by SMS']],
    ],
];
