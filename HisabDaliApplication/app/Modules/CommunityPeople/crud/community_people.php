<?php

// M48.01 What M10 cannot hold of a member or donor (community_people): the person is a party with the role member or donor.
// Generated with: php artisan hisab:crud community_people. Changed by hand after that (batch 29; keep when regenerating): there is no page
// of this table by itself; /panel/mosque_members and /panel/mosque_donors list the people of M10 with their row, Support\People is the only
// writer, and the columns of the consent and of "nameless" are set by it alone.

return [
    'model' => 'CommunityPerson',
    'table' => 'community_people',
    'route' => 'community_people',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M48.01',
    'permission' => 'community.mosque.member',
    'menu' => false,
    'order_by' => ['number' => 'asc'],

    'fields' => [
        'number' => ['type' => 'integer', 'min' => 1, 'max' => 999999],
        'member_since' => ['type' => 'date'],
        'member_until' => ['type' => 'date'],
        'member_end_reason' => ['type' => 'text', 'max' => 200, 'list' => false],
        'member_note' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
        'donor_since' => ['type' => 'date'],
        'donor_until' => ['type' => 'date'],
        'donor_end_reason' => ['type' => 'text', 'max' => 200, 'list' => false],
        'donor_note' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'show_name' => ['type' => 'boolean', 'default' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'সদস্য ও দাতা', 'singular' => 'সদস্য বা দাতা',
            'fields' => ['number' => 'সদস্য নম্বর', 'member_since' => 'কবে থেকে সদস্য', 'member_until' => 'কবে পর্যন্ত', 'member_end_reason' => 'কারণ', 'member_note' => 'নোট', 'donor_since' => 'কবে থেকে দাতা', 'donor_until' => 'কবে পর্যন্ত', 'donor_end_reason' => 'কারণ', 'donor_note' => 'নোট', 'show_name' => 'সবার জন্য খোলা পাতায় নাম দেখানো যাবে']],
        'en' => ['title' => 'Members and donors', 'singular' => 'Member or donor',
            'fields' => ['number' => 'Member number', 'member_since' => 'Member since', 'member_until' => 'Until', 'member_end_reason' => 'Reason', 'member_note' => 'Note', 'donor_since' => 'Donor since', 'donor_until' => 'Until', 'donor_end_reason' => 'Reason', 'donor_note' => 'Note', 'show_name' => 'The name may be shown on public pages']],
    ],

    'examples' => [
        ['number' => 1, 'member_since' => '2026-01-10'],
        ['number' => 2, 'member_since' => '2026-02-01'],
    ],
];
